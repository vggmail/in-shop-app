<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Payments\PayURefund;
use Closure;
use Illuminate\Support\Facades\DB;

/** Cancels an order (stock, history) and refunds an online payment, both only once. */
class OrderCancellation
{
    public function __construct(private OrderWorkflow $workflow, private PayURefund $refunds, private OrderPaymentRecorder $payments)
    {
    }

    /**
     * @param  Closure(Order): void|null  $check  may this order be cancelled? Runs with the order locked
     * @return array{changed: bool, refund: ?array} refund: null when nothing was paid online
     *
     * @throws InvalidStatusChange
     */
    public function cancel(Order $order, ?string $reason = null, ?bool $returnStock = null, ?Closure $check = null, ?string $actor = null): array
    {
        $changed = DB::transaction(function () use ($order, $reason, $returnStock, $check, $actor) {
            $check && $check(Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail());

            return $this->workflow->move($order, OrderStatus::CANCELLED, $reason, $returnStock, $actor);
        });

        // The one who changed the status refunds; a second click finds it cancelled already
        $payment = $changed ? $order->payments()->where('method', 'PayU')->where('status', 'Paid')->whereNotNull('transaction_id')->first() : null;
        $refund = $payment ? $this->refunds->refund($order, $payment) : null;
        if ($refund['status'] ?? false) {
            $this->payments->correct($order, 'Refunded');
        }

        return ['changed' => $changed, 'refund' => $refund ? $refund + ['amount' => (float) $payment->amount] : null];
    }
}
