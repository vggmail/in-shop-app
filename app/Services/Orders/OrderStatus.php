<?php

namespace App\Services\Orders;

/** The statuses of an order and which one may follow which. */
final class OrderStatus
{
    public const PENDING_PAYMENT = 'Pending Payment'; // online payment not finished
    public const PAYMENT_FAILED = 'Payment Failed';
    public const PENDING = 'Pending';                 // new online order, nobody has taken it yet
    public const ACCEPTED = 'Accepted';
    public const PREPARING = 'Preparing';
    public const READY = 'Ready';
    public const SERVED = 'Served';                   // left the kitchen; a bill may still be open
    public const COMPLETED = 'Completed';
    public const CANCELLED = 'Cancelled';

    /** In this order. Steps may be skipped (a small cafe goes straight to Completed). */
    public const FLOW = [self::PENDING, self::ACCEPTED, self::PREPARING, self::READY, self::SERVED, self::COMPLETED];

    /** Somebody still has to do something. */
    public const OPEN = [self::PENDING, self::ACCEPTED, self::PREPARING, self::READY, self::SERVED];

    public const IN_KITCHEN = [self::PENDING, self::ACCEPTED, self::PREPARING, self::READY];

    public const UNPAID_ONLINE = [self::PENDING_PAYMENT, self::PAYMENT_FAILED];

    /** Nothing is sold: the order does not use stock. */
    public const VOID = [self::PAYMENT_FAILED, self::CANCELLED];

    public const CLOSED = [self::COMPLETED, self::CANCELLED];

    /** The counter may change the items of an unpaid order in these statuses (any time, with orders.edit). */
    public const STAFF_EDITABLE = [self::PENDING, self::ACCEPTED, self::PREPARING, self::READY, self::SERVED];

    /** One step back, for a wrong tap. */
    private const UNDO = [self::READY => self::PREPARING, self::SERVED => self::READY];

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::next($from), true);
    }

    /** @return string[] every status this one may change to */
    public static function next(string $from): array
    {
        if (in_array($from, self::CLOSED, true)) {
            return [];
        }
        if (in_array($from, self::UNPAID_ONLINE, true)) {
            // Accepting an unpaid order is a decision of the staff (e.g. the guest pays cash)
            return array_merge(
                $from === self::PENDING_PAYMENT ? [self::PAYMENT_FAILED] : [],
                [self::PENDING, self::ACCEPTED, self::PREPARING, self::CANCELLED]
            );
        }

        $position = array_search($from, self::FLOW, true); // false: a status from before this list existed
        $next = $position === false ? self::FLOW : array_slice(self::FLOW, $position + 1);
        if (isset(self::UNDO[$from])) {
            array_unshift($next, self::UNDO[$from]);
        }

        return [...$next, self::CANCELLED];
    }

    /** What people read. "Served" means something else for an order that leaves the cafe. */
    public static function label(string $status, ?string $orderType = null): string
    {
        return match (true) {
            $status === self::SERVED && $orderType === 'Takeaway' => 'Handed over',
            $status === self::SERVED && $orderType === 'Home Delivery' => 'Out for delivery',
            default => $status,
        };
    }

    /** Bootstrap classes of the badge or dropdown. */
    public static function color(string $status): string
    {
        return match ($status) {
            self::PENDING => 'bg-primary text-white',
            self::ACCEPTED, self::READY => 'bg-info text-dark',
            self::PREPARING, self::PENDING_PAYMENT => 'bg-warning text-dark',
            self::CANCELLED, self::PAYMENT_FAILED => 'bg-danger text-white',
            self::SERVED => 'bg-secondary text-white',
            default => 'bg-success text-white',
        };
    }
}
