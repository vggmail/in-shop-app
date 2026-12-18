<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Repositories\OrderRepository;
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
    /** Order statuses that move on to the kitchen once paid; later statuses are kept. */
    private const AWAITING_PAYMENT = ['Pending Payment', 'Payment Failed'];

    public function __construct(private OrderRepository $orders)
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

            $fresh->payment_status = 'Paid';
            if (in_array($fresh->status, self::AWAITING_PAYMENT, true)) {
                $fresh->status = 'Preparing';
            }
            $fresh->save();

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

    /** Does the amount the gateway reports match what the order costs? */
    public static function amountMatches(Order $order, $amount): bool
    {
        return is_numeric($amount) && abs((float) $amount - (float) $order->grand_total) < 0.01;
    }
}
