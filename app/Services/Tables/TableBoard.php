<?php

namespace App\Services\Tables;

use App\Models\Order;
use App\Models\RestaurantTable;
use Illuminate\Support\Collection;

/** What the Table View shows: every table with the open dine-in orders on it. */
class TableBoard
{
    public const CLOSED = ['Completed', 'Cancelled', 'Delivered', 'Payment Failed'];

    /** An online payment nobody finished stops holding the table after this many minutes. */
    public const UNPAID_HOLD_MINUTES = \App\Services\Orders\OrderWorkflow::UNPAID_MINUTES;

    public static function openOrders()
    {
        return Order::where('order_type', 'Dine-in')
            ->where(fn ($q) => $q->whereNotNull('table_id')->orWhere('table_number', '<>', ''))
            ->whereNotIn('status', self::CLOSED)
            ->where(fn ($q) => $q->where('status', '<>', 'Pending Payment')->orWhere('created_at', '>=', now()->subMinutes(self::UNPAID_HOLD_MINUTES)));
    }

    /** Changes whenever something on the screen changes (for polling). */
    public function version(): string
    {
        return \App\Realtime\Etag::versionOf(self::openOrders()->orderBy('id')->get(['id', 'status', 'payment_status', 'updated_at']))
            .'#'.\App\Realtime\Etag::versionOf(RestaurantTable::ordered()->get(['id', 'updated_at', 'sort_order']));
    }

    /** @return Collection<string, Collection<int, array>> section => tiles */
    public function sections(): Collection
    {
        $orders = self::openOrders()->orderBy('id')->get();
        $byTable = $orders->whereNotNull('table_id')->groupBy('table_id');

        // A table that was switched off or deleted stays visible while guests still sit there
        $tiles = RestaurantTable::withTrashed()->ordered()->get()
            ->filter(fn ($t) => ($t->is_active && ! $t->trashed()) || $byTable->has($t->id))
            ->map(fn ($t) => $this->tile($t->name, $byTable->get($t->id, collect()), $t) + ['section' => $t->section]);

        // Numbers typed at the counter that are not one of the tables
        $other = $orders->whereNull('table_id')->groupBy('table_number')
            ->map(fn ($group, $number) => $this->tile((string) $number, $group) + ['section' => 'Other'])->values();

        return $tiles->concat($other)->groupBy('section');
    }

    private function tile(string $name, Collection $orders, ?RestaurantTable $table = null): array
    {
        return [
            'name' => $name,
            'label' => RestaurantTable::label($name),
            'table' => $table,
            'orders' => $orders,
            'total' => $orders->sum('grand_total'),
            'state' => match (true) {
                $orders->isEmpty() => $table?->is_reserved ? 'reserved' : 'blank',
                $orders->every(fn ($o) => $o->payment_status === 'Paid') => 'paid',
                $orders->contains(fn ($o) => in_array($o->status, ['Preparing', 'Ready'])) => 'printed',
                default => 'running',
            },
        ];
    }
}
