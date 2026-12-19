<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayURefund
{
    /** @return array{status: bool, refund_id?: string, message?: string} */
    public function refund(Order $order, Payment $payment): array
    {
        // The money goes back from the account it was paid into
        $attempts = PaymentAttempt::where('order_id', $order->id)->latest('id');
        $attempt = (clone $attempts)->where('mihpayid', $payment->transaction_id)->first() ?? $attempts->first();
        $account = PayUAccount::thatTook($attempt, app('tenant'));
        $token = uniqid('refund_', true);

        if (! $account) {
            Log::error("PayU refund for order {$order->order_number}: the PayU account it was paid into is not saved any more.");
            $payment->update(['refund_status' => 'Failed', 'refund_id' => $token]);

            return ['status' => false, 'message' => 'This order was paid into another PayU account. Refund it from the PayU dashboard.'];
        }

        $command = 'cancel_refund_transaction';
        try {
            $response = Http::asForm()->timeout(30)->post($account->serviceUrl(), [
                'key' => $account->key,
                'command' => $command,
                'var1' => $payment->transaction_id,
                'var2' => $token, // unique per refund
                'var3' => number_format($payment->amount, 2, '.', ''),
                'hash' => $account->signCommand($command, (string) $payment->transaction_id),
            ]);
            $result = $response->json() ?? [];
            Log::info("PayU refund for order {$order->order_number}", ['amount' => $payment->amount, 'status' => $result['status'] ?? null, 'msg' => $result['msg'] ?? null]);
        } catch (\Throwable $e) {
            Log::error("PayU refund for order {$order->order_number} failed: ".$e->getMessage());
            $result = ['msg' => $e->getMessage()];
        }

        // 1 = accepted; the bank still needs a few days
        if (($result['status'] ?? null) == 1) {
            $id = (string) ($result['request_id'] ?? $token);
            $payment->update(['status' => 'Refunded', 'refund_id' => $id, 'refund_status' => 'Initiated', 'refund_amount' => $payment->amount]);

            return ['status' => true, 'refund_id' => $id];
        }
        $payment->update(['refund_status' => 'Failed', 'refund_id' => $token]);

        return ['status' => false, 'message' => $result['msg'] ?? 'Refund failed.'];
    }
}
