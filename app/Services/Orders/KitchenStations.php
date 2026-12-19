<?php

namespace App\Services\Orders;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;

/**
 * Kitchen and bar make their own lines of the same order. Each station marks its
 * lines done; the order is Ready once every line is done.
 */
class KitchenStations
{
    public function __construct(private OrderWorkflow $workflow)
    {
    }

    /** A station name from the request, or null for the screen that shows every station. */
    public static function from(?string $station): ?string
    {
        return $station !== null && array_key_exists($station, Item::STATIONS) ? $station : null;
    }

    /**
     * The station's lines are done ($station), or every line when $station is null.
     * The order moves to Ready when nothing is left. Throws InvalidStatusChange when
     * the station is asked to finish an order nobody started.
     */
    public function markDone(Order $order, ?string $station): void
    {
        DB::transaction(function () use ($order, $station) {
            $fresh = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if ($station !== null && $fresh->status !== OrderStatus::PREPARING) {
                throw new InvalidStatusChange($fresh->status, OrderStatus::READY);
            }

            OrderItem::where('order_id', $fresh->id)->whereNull('prepared_at')
                ->when($station, fn ($q) => $q->where('station', $station))
                ->update(['prepared_at' => now()]);
            $fresh->touch(); // the screens see the change

            if (OrderItem::where('order_id', $fresh->id)->whereNull('prepared_at')->doesntExist()) {
                $this->workflow->move($fresh, OrderStatus::READY);
            }
            $order->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
