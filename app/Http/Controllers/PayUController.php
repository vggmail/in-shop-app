<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Tenant;
use App\Repositories\OrderRepository;
use App\Services\Orders\OrderAccess;
use App\Services\Orders\OrderStatus;
use App\Services\Orders\OrderWorkflow;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Payments\PayUAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Online payment through PayU. Anyone can open the return addresses, so nothing a message says
 * counts before PayUAccount::signed() has checked it. The salt and the hash we expect are never
 * written to the log, the database or a page: either one is enough to forge a payment.
 */
class PayUController extends Controller
{
    public function __construct(protected OrderRepository $orderRepo)
    {
    }

    public function pay(Request $request, $order_number)
    {
        // The payment form contains the customer's name, e-mail and phone
        $order = app(OrderAccess::class)->find($order_number);
        if (! $order) {
            return CustomerOrderController::unavailable();
        }
        if ($order->payment_status === 'Paid' || $order->status === OrderStatus::CANCELLED) {
            return redirect()->route('home.orderSuccess', $order->order_number); // nothing to pay
        }

        $account = PayUAccount::accepting($this->cafe());
        if (! $account) {
            Log::warning("PayU: order {$order->order_number} cannot be paid online, this cafe has no active PayU account.");

            return view('order-failed', ['message' => 'Online payment is not available right now. Please pay at the counter.', 'order' => null]);
        }

        $customer = $order->customer;
        $firstname = preg_replace('/[^a-zA-Z]/', '', $customer->name ?? 'Customer');
        $email = trim($customer->email ?? (($customer->phone ?? '').'@shop.com'));
        $phone = trim($customer->phone ?? '');
        $site = $request->getSchemeAndHttpHost();

        $data = [
            'key' => $account->key,
            'txnid' => substr($order->order_number, 0, 20).'T'.substr((string) time(), -4), // PayU allows 25 characters
            'amount' => number_format($order->grand_total, 2, '.', ''),
            'productinfo' => 'ORD'.substr(preg_replace('/[^a-zA-Z0-9]/', '', $order->order_number), -10),
            'firstname' => strlen($firstname) < 2 ? 'Customer' : $firstname,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'customer@shop.com',
            'phone' => strlen($phone) < 10 ? '9999999999' : $phone,
            'surl' => $site.'/payu/success',
            'furl' => $site.'/payu/failure',
            'pg' => '', 'bankcode' => '', 'ccnum' => '', 'ccexpmon' => '', 'ccexpyr' => '', 'ccvv' => '', 'ccname' => '', 'txn_s2s_flow' => '',
            'baseUrl' => $account->paymentUrl(),
        ];
        // PayU's UPI Intent flow
        if (in_array($request->input('payment_method'), ['UPI', 'PayU'], true)) {
            $data['pg'] = $data['bankcode'] = 'UPI';
        }

        PaymentAttempt::create([
            'order_id' => $order->id, 'txnid' => $data['txnid'], 'status' => 'Initiated', 'amount' => $data['amount'], 'request_data' => $data,
        ]);
        Log::info("PayU: payment {$data['txnid']} started for order {$order->order_number}");
        $data['hash'] = $account->signPayment($data);

        return view('payu.redirect', compact('data'));
    }

    public function success(Request $request)
    {
        $data = $request->all();
        if (! isset($data['status'])) {
            return redirect()->route('home')->with('info', 'Redirected from payment.');
        }

        $attempt = $this->signedAttempt($data);
        if (! $attempt || ! $this->isPaid($data)) {
            return $this->failure($request);
        }

        $order = $attempt->order;
        if (! $this->amountIsRight($attempt, $data)) {
            return redirect()->route('home')->with('error', 'Payment amount did not match the order. Please contact the store.');
        }

        // Marks it paid once: a refreshed success page or the webhook arriving
        // first does not reset the order or send the invoice again.
        $recorded = $this->record($order, $data);
        $this->note($attempt, 'Success', $data);
        Log::info("PayU: order {$order->order_number} ".($recorded ? 'marked as Paid' : 'was already Paid'));

        // Coming back from PayU the browser starts a new session: this one paid the order
        app(OrderAccess::class)->remember($order);

        return redirect()->route('home.orderSuccess', $order->order_number)->with('success', 'Payment Successful!');
    }

    /** PayU server to server: arrives also when the customer closed the browser. */
    public function webhook(Request $request)
    {
        $data = $request->all();
        if (! isset($data['status'])) {
            return response('Invalid Data', 400);
        }

        $attempt = $this->signedAttempt($data);
        if (! $attempt || ! $this->isPaid($data)) {
            return response('Hash Mismatch', 400);
        }

        $order = $attempt->order;
        if ($this->amountIsRight($attempt, $data) && $this->record($order, $data, notify: false)) {
            $this->note($attempt, 'Success (S2S)', $data);
            Log::info("PayU S2S: order {$order->order_number} marked as Paid");

            // Only the call that recorded the payment gets here
            $this->orderRepo->sendInvoiceEmail($order);
            $this->orderRepo->sendOrderWhatsAppNotification($order);
        }

        return response('OK', 200);
    }

    public function failure(Request $request)
    {
        $data = $request->all();
        // Only PayU itself may fail an order: anyone can open this address with an order number
        $attempt = $this->signedAttempt($data);
        if ($attempt && $this->isPaid($data)) {
            return $this->success($request); // paid, only sent to the wrong address
        }
        $order = $attempt?->order;
        $message = 'Your payment was not successful.';

        if ($attempt) {
            $reason = $data['error_Message'] ?? $data['field9'] ?? null;
            $message = is_string($reason) && $reason !== '' ? $reason : $message;
            app(OrderAccess::class)->remember($order); // for "Retry payment"
            if ($order->status === OrderStatus::PENDING_PAYMENT) {
                rescue(fn () => app(OrderWorkflow::class)->move($order, OrderStatus::PAYMENT_FAILED, 'PayU: payment failed', actor: 'System'));
            }
            $this->note($attempt, 'Failed', $data, $message);
        }

        return view('order-failed', compact('message', 'order'));
    }

    private function cafe(): ?Tenant
    {
        return app()->bound('tenant') ? app('tenant') : Tenant::first();
    }

    /**
     * The payment this message is about, if the message is really from PayU, for the account of
     * this cafe, and about a payment that was started here. Otherwise null.
     */
    private function signedAttempt(array $data): ?PaymentAttempt
    {
        $txnid = is_string($data['txnid'] ?? null) ? $data['txnid'] : '';
        if (! PayUAccount::of($this->cafe())?->signed($data)) {
            Log::warning('PayU: message refused, not signed for this cafe', ['txnid' => substr($txnid, 0, 40), 'ip' => request()->ip()]);
            // Shows the staff that something came. A payment that is already decided is not touched
            PaymentAttempt::where('txnid', $txnid)->where('status', 'Initiated')
                ->update(['status' => 'Refused', 'error_message' => 'A message came that is not signed with the salt of this cafe. If customers did pay, check the salt in Payment Settings.']);

            return null;
        }
        $attempt = PaymentAttempt::with('order')->where('txnid', $txnid)->latest('id')->first();
        if (! $attempt?->order) {
            Log::error('PayU: signed message for a payment that was not started here', ['txnid' => substr($txnid, 0, 40)]);

            return null;
        }

        return $attempt;
    }

    private function isPaid(array $data): bool
    {
        return in_array($data['status'] ?? null, ['success', 'completed'], true);
    }

    private function amountIsRight(PaymentAttempt $attempt, array $data): bool
    {
        if (OrderPaymentRecorder::amountMatches($attempt->order, $data['amount'] ?? null)) {
            return true;
        }
        Log::error("PayU: amount mismatch for order {$attempt->order->order_number}. Paid: ".(is_scalar($data['amount'] ?? null) ? $data['amount'] : '?').", order total: {$attempt->order->grand_total}");
        $this->note($attempt, 'Amount Mismatch', $data);

        return false;
    }

    private function record(Order $order, array $data, bool $notify = true): bool
    {
        return app(OrderPaymentRecorder::class)->markPaid($order, [
            'method' => 'PayU', 'amount' => $data['amount'], 'transaction_id' => $data['mihpayid'] ?? $data['txnid'],
        ], notify: $notify);
    }

    /** What PayU answered, for the payment page of the staff. A payment that went through is not overwritten by a late failure. */
    private function note(PaymentAttempt $attempt, string $status, array $data, ?string $error = null): void
    {
        if ($status === 'Failed' && str_starts_with($attempt->status, 'Success')) {
            return;
        }
        unset($data['hash']);
        $attempt->update(['status' => $status, 'mihpayid' => $data['mihpayid'] ?? null, 'response_data' => $data, 'error_message' => $error]);
    }
}
