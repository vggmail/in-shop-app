<?php

namespace App\Services\Orders;

use RuntimeException;

class InvalidStatusChange extends RuntimeException
{
    public function __construct(public readonly string $from, public readonly string $to)
    {
        parent::__construct(in_array($from, OrderStatus::CLOSED, true)
            ? 'This order is already '.strtolower($from).'.'
            : "An order that is \"{$from}\" cannot be changed to \"{$to}\".");
    }
}
