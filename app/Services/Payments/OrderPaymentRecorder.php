<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Repositories\OrderRepository;
use App\Services\Orders\OrderStatus;
use App\Services\Orders\OrderWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Marks an order as paid exactly once. The order row is locked while it is
 * checked and updated, so a gateway redirect, its webhook and a refreshed
 * success page arriving together still record one payment and send one
 * invoice. Anything after the first call is a no-op that returns false.
 */
class OrderPaymentRecorder
{
    public function __construct(private OrderRepository $orders, private OrderWorkflow $workflow)
    {
    }

    /**
     * @param  array  $payment  method, amount, transaction_id ... for the payments row
     * @return bool  true if this call marked it paid; false if it already was
     */
    public function markPaid(Order $order, array $payment, bool $notify = true): bool
    {
        $paid = DB::transaction(function () use ($order, $payment) {
            $fresh = Order::whereKey($order->getKey())->lockForUpdate()->first();
            if (! $fresh || $fresh->payment_status === 'Paid') {
                return null;
            }

            $before = $fresh->payment_status;
            $fresh->payment_status = 'Paid';
            $fresh->save();
            OrderEvent::log($fresh, 'payment', $before, 'Paid', trim(($payment['method'] ?? '').($fresh->status === OrderStatus::CANCELLED ? ' · the order was already cancelled: refund it' : ''), ' ·') ?: null);
            $this->workflow->paid($fresh); // an online order now goes to the staff; a served one is done

            Payment::updateOrCreate(
                ['order_id' => $fresh->id],
                array_merge(['date' => now()->toDateString()], $payment, ['status' => 'Paid'])
            );

            return $fresh;
        });

        if (! $paid) {
            Log::info('Payment already recorded; skipped duplicate', ['order' => $order->order_number]);

            return false;
        }

        $order->setRawAttributes($paid->getAttributes(), true);

        if ($notify) {
            $this->orders->sendInvoiceEmail($paid);
            $this->orders->sendOrderWhatsAppNotification($paid);
        }

        return true;
    }

    /** Staff correct the payment status by hand: back to Pending, or Refunded. */
    public function correct(Order $order, string $status): void
    {
        DB::transaction(function () use ($order, $status) {
            $fresh = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->payment_status === $status) {
                return;
            }
            OrderEvent::log($fresh, 'payment', $fresh->payment_status, $status);
            $fresh->update(['payment_status' => $status]);
            Payment::where('order_id', $fresh->id)->get()->each->update(['status' => $status]); // one by one: Payment keeps paid_at and refunded_at
        });
    }

    /** Does the amount the gateway reports match what the order costs? */
    public static function amountMatches(Order $order, $amount): bool
    {
        return is_numeric($amount) && abs((float) $amount - (float) $order->grand_total) < 0.01;
    }
}
