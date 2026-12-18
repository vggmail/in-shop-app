<?php

namespace App\Services\Orders;

use App\Models\Order;

/**
 * A customer may change or cancel an order for 60 seconds. The time runs on the
 * server from the moment the order was saved; the timer on the phone is only
 * for show. Cooking ends it earlier: food that is being made cannot be undone.
 */
final class CustomerWindow
{
    public const SECONDS = 60;

    public static function secondsLeft(Order $order): int
    {
        if ($order->source !== 'Online' || ! in_array($order->status, [OrderStatus::PENDING_PAYMENT, OrderStatus::PENDING, OrderStatus::ACCEPTED], true)) {
            return 0;
        }

        return (int) max(0, $order->created_at->getTimestamp() + self::SECONDS - now()->getTimestamp());
    }

    public static function canCancel(Order $order): bool
    {
        return self::secondsLeft($order) > 0;
    }

    /** Not while an online payment for this amount is running or done. */
    public static function canEdit(Order $order): bool
    {
        return self::canCancel($order) && $order->status !== OrderStatus::PENDING_PAYMENT && $order->payment_status === 'Pending';
    }

    /** Call with the order locked. */
    public static function ensureCanCancel(Order $order): void
    {
        if (! self::canCancel($order)) {
            throw new ChangeNotAllowed(self::reason($order));
        }
    }

    public static function ensureCanEdit(Order $order): void
    {
        self::ensureCanCancel($order);
        if (! self::canEdit($order)) {
            throw new ChangeNotAllowed('This order is paid online, so its items cannot be changed. You can cancel it instead.');
        }
    }

    private static function reason(Order $order): string
    {
        return match (true) {
            in_array($order->status, OrderStatus::CLOSED, true) => 'This order is already '.strtolower($order->status).'.',
            in_array($order->status, [OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::SERVED], true) => 'The kitchen has already started your order. Please ask our staff.',
            default => 'An order can only be changed within '.self::SECONDS.' seconds. Please ask our staff.',
        };
    }
}
