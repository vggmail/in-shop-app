<?php

namespace App\Services\Orders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderEvent;
use Illuminate\Support\Facades\DB;

/**
 * The only place where the status of an order changes. The row is locked, so
 * two screens tapping at the same time cannot overwrite each other; each
 * change is checked, written to the order's history and settles the stock.
 */
class OrderWorkflow
{
    /** An online payment nobody finished is given up after this many minutes. */
    public const UNPAID_MINUTES = 30;

    public function __construct(private OrderStock $stock)
    {
    }

    /**
     * @param  bool|null  $returnStock  only for Cancelled; null = returnsStock()
     * @return bool  false when the order already had this status
     *
     * @throws InvalidStatusChange
     */
    public function move(Order $order, string $to, ?string $note = null, ?bool $returnStock = null, ?string $actor = null): bool
    {
        [$fresh, $changed] = DB::transaction(function () use ($order, $to, $note, $returnStock, $actor) {
            $fresh = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->status === $to) {
                return [$fresh, false];
            }
            if (! OrderStatus::canMove($fresh->status, $to)) {
                throw new InvalidStatusChange($fresh->status, $to);
            }

            $this->apply($fresh, $to, $note, $returnStock, $actor);

            // Nothing left to do. A delivery is only done when the rider is back.
            if ($to === OrderStatus::SERVED && $fresh->payment_status === 'Paid' && $fresh->order_type !== 'Home Delivery') {
                $this->apply($fresh, OrderStatus::COMPLETED, 'Already paid', null, $actor);
            }

            return [$fresh, true];
        }, 3);

        $order->setRawAttributes($fresh->getAttributes(), true);

        return $changed;
    }

    /** Is the food of this order still unused? Suggestion for the cancel screen. */
    public static function returnsStock(Order $order): bool
    {
        return ! in_array($order->status, [OrderStatus::READY, OrderStatus::SERVED], true)
            && $order->created_at?->gt(now()->subDay()); // older: the stock has most likely been counted since
    }

    /** The order was just paid, inside the transaction that has it locked. */
    public function paid(Order $locked): void
    {
        if (in_array($locked->status, OrderStatus::UNPAID_ONLINE, true)) {
            $this->apply($locked, OrderStatus::PENDING, 'Paid online');
        } elseif ($locked->status === OrderStatus::SERVED) {
            $this->apply($locked, OrderStatus::COMPLETED, 'Paid');
        }
    }

    /**
     * Online payments nobody finished give their stock back. Runs before each
     * new order, the moment the stock is needed, so no cron job is required.
     * A payment that still arrives later brings the order back (see paid()).
     */
    public function expireUnpaid(): void
    {
        $direct = app()->bound('tenant') && app('tenant')->upi_id; // paid to the cafe's own UPI ID: staff confirm it by hand

        Order::where('status', OrderStatus::PENDING_PAYMENT)
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(self::UNPAID_MINUTES)])
            ->when($direct, fn ($q) => $q->where('payment_method', '<>', 'UPI'))
            ->limit(20)->get()
            ->each(fn ($order) => rescue(fn () => $this->move($order, OrderStatus::PAYMENT_FAILED, 'Not paid in time', actor: 'System')));
    }

    private function apply(Order $order, string $to, ?string $note, ?bool $returnStock = null, ?string $actor = null): void
    {
        $from = $order->status;
        $returnStock ??= self::returnsStock($order);
        $wasVoid = in_array($from, OrderStatus::VOID, true);
        $isVoid = in_array($to, OrderStatus::VOID, true);

        $order->status = $to;
        $order->save();

        if ($to === OrderStatus::PAYMENT_FAILED || ($to === OrderStatus::CANCELLED && $returnStock)) {
            $this->stock->giveBack($order, $to);
        } elseif ($wasVoid && ! $isVoid) {
            $this->stock->takeAgain($order, 'Paid after all');
        }
        if ($wasVoid !== $isVoid) {
            $this->countForCustomer($order, $isVoid ? -1 : 1);
        }

        OrderEvent::log($order, 'status', $from, $to, $note, $actor);
    }

    private function countForCustomer(Order $order, int $sign): void
    {
        $customer = $order->customer_id ? Customer::withTrashed()->lockForUpdate()->find($order->customer_id) : null;
        $customer?->forceFill([
            'total_orders' => max(0, $customer->total_orders + $sign),
            'total_spending' => max(0, $customer->total_spending + $sign * $order->grand_total),
        ])->saveQuietly();
    }
}
