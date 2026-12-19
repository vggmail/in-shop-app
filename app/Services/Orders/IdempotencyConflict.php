<?php

namespace App\Services\Orders;

use App\Models\Order;

/** The key was already used for a different order (e.g. the cart changed after a lost response). */
class IdempotencyConflict extends \RuntimeException
{
    public function __construct(public readonly Order $existing)
    {
        parent::__construct('This order was already placed as #'.$existing->order_number.'. Refresh the page before placing another order.');
    }
}
