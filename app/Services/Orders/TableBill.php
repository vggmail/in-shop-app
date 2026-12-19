<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Tables\TableBoard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The counter's bill for a table: every open order of the table, paid in one go. */
class TableBill
{
    public const METHODS = ['Cash', 'Card', 'UPI'];

    public function __construct(private OrderPaymentRecorder $payments)
    {
    }

    /** Open orders of one table (linked table, or the number typed at the counter). */
    public function openOrders(?int $tableId, ?string $tableNumber): Collection
    {
        return $this->open()
            ->when($tableId, fn ($q) => $q->where('table_id', $tableId), fn ($q) => $q->whereNull('table_id')->where('table_number', (string) $tableNumber))
            ->get();
    }

    /** Only the orders that still have to be paid. */
    public function unpaid(?int $tableId, ?string $tableNumber): Collection
    {
        return $this->openOrders($tableId, $tableNumber)->where('payment_status', 'Pending')->values();
    }

    /** One entry per table that still has something to pay. @return Collection<int, array> */
    public function groups(): Collection
    {
        return $this->open()->where('payment_status', 'Pending')->with('table')->get()
            ->groupBy(fn (Order $order) => $order->table_id ? 'id:'.$order->table_id : 'no:'.$order->table_number)
            ->map(function (Collection $orders) {
                $first = $orders->first();

                return [
                    'label' => $first->table?->label ?? 'Table '.$first->table_number,
                    'count' => $orders->count(),
                    'due' => round((float) $orders->sum('grand_total'), 2),
                    'query' => $first->table_id ? ['table_id' => $first->table_id] : ['table_number' => (string) $first->table_number],
                ];
            })
            ->values();
    }

    /**
     * Marks every given order paid with this method, all in one transaction: either
     * the whole bill is paid or none of it. Orders paid meanwhile are skipped.
     *
     * @return array{orders: int, total: float}
     */
    public function settle(Collection $orders, string $method): array
    {
        return DB::transaction(function () use ($orders, $method) {
            $paid = 0;
            $total = 0.0;
            foreach ($orders as $order) {
                // The method the guest actually used is what the order records
                Order::whereKey($order->id)->where('payment_status', 'Pending')->update(['payment_method' => $method]);
                $fresh = Order::find($order->id);
                if ($fresh && $this->payments->markPaid($fresh, ['method' => $method, 'amount' => $fresh->grand_total], notify: false)) {
                    $paid++;
                    $total += (float) $fresh->grand_total;
                }
            }

            return ['orders' => $paid, 'total' => round($total, 2)];
        });
    }

    private function open()
    {
        return TableBoard::openOrders()->whereIn('status', OrderStatus::OPEN)->with('items')->orderBy('id');
    }
}
