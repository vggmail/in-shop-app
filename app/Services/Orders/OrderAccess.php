<?php

namespace App\Services\Orders;

use App\Models\Order;

/** Who may open an order in the online menu: an order number alone can be guessed. */
class OrderAccess
{
    private const KEY = 'my_orders';

    /** This phone placed (or paid) the order. */
    public function remember(Order $order): void
    {
        $mine = array_diff($this->remembered(), [$order->id]);
        session([self::KEY => array_slice([...$mine, $order->id], -30)]);
    }

    public function allows(Order $order): bool
    {
        return in_array($order->id, $this->remembered(), true)
            || ($order->customer_id && (int) session('customer_id') === (int) $order->customer_id)
            || auth()->user()?->can('orders.view');
    }

    /** The order, if it exists and this visitor may see it; otherwise null for both. */
    public function find(string $orderNumber): ?Order
    {
        $order = Order::where('order_number', $orderNumber)->first();

        return $order && $this->allows($order) ? $order : null;
    }

    /** @return int[] */
    private function remembered(): array
    {
        return array_values(array_filter((array) session(self::KEY), 'is_int'));
    }
}
