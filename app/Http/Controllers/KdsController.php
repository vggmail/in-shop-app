<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Realtime\Etag;
use App\Services\Orders\CustomerWindow;
use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\KitchenStations;
use App\Services\Orders\OrderStatus;
use App\Services\Orders\OrderWorkflow;
use Illuminate\Http\Request;

class KdsController extends Controller
{
    /**
     * Main KDS board view. The cards are drawn in the browser from the same
     * data the live sync sends, so an order always looks the same.
     * ?station=kitchen|bar shows only that station's lines.
     */
    public function index(Request $request)
    {
        $station = KitchenStations::from($request->query('station'));

        return view('admin.kds.index', ['board' => $this->board($station), 'station' => $station]);
    }

    /**
     * AJAX: a station (or the whole kitchen) marks its lines done, or moves the order on.
     */
    public function updateStatus(Request $request, $id, OrderWorkflow $workflow, KitchenStations $stations)
    {
        $data = $request->validate([
            'status' => 'required|in:Preparing,Ready,Served,Completed',
            'station' => 'nullable|string|in:'.implode(',', array_keys(Item::STATIONS)),
        ]);
        $order = Order::findOrFail($id);
        $station = KitchenStations::from($data['station'] ?? null);

        try {
            if ($data['status'] === OrderStatus::READY) {
                $stations->markDone($order, $station);
            } else {
                // The kitchen hands over; whether the order is complete depends on the bill.
                // ("Completed" is what a screen opened before this change still sends.)
                $to = $data['status'] === OrderStatus::COMPLETED ? OrderStatus::SERVED : $data['status'];
                $workflow->move($order, $to);
            }
        } catch (InvalidStatusChange $e) {
            return response()->json(['success' => false, 'status' => $e->from, 'message' => $e->getMessage()], 409);
        }

        return response()->json(['success' => true, 'status' => $order->fresh()->status]);
    }

    /**
     * AJAX: Poll for new/updated orders (for auto-refresh without full page reload).
     */
    public function poll(Request $request)
    {
        $station = KitchenStations::from($request->query('station'));

        // Cheap fingerprint first: when nothing on this screen changed the
        // screen gets "304 Not Modified" and the orders are not loaded at all.
        // undone_count: a station finishing its lines changes the screen even within the same second
        $version = Etag::versionOf($this->kitchenOrders($station)
            ->withCount(['items as undone_count' => fn ($q) => $q->whereNull('prepared_at')])
            ->get());

        return Etag::json($request, $version, fn () => $this->board($station));
    }

    /**
     * Order preparation history of one day: when each order was placed, started,
     * ready and closed, and how long the kitchen took.
     */
    public function history(Request $request)
    {
        $date = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? now()->toDateString();

        $orders = Order::with(['items', 'events' => fn ($q) => $q->where('type', '!=', 'payment')])
            ->whereDate('created_at', $date)
            ->whereHas('events', fn ($q) => $q->where('to_value', OrderStatus::PREPARING))
            ->orderBy('created_at')->orderBy('id')->limit(300)->get();

        $rows = $orders->map(function (Order $order) {
            $placed = $order->created_at;
            $started = $this->at($order, OrderStatus::PREPARING);
            $ready = $this->at($order, OrderStatus::READY);
            $closed = $this->at($order, OrderStatus::SERVED) ?? $this->at($order, OrderStatus::COMPLETED) ?? $this->at($order, OrderStatus::CANCELLED);

            return [
                'order' => $order,
                'placed' => $placed,
                'started' => $started,
                'ready' => $ready,
                'closed' => $closed,
                'cook_minutes' => $started && $ready ? (int) round($started->diffInSeconds($ready) / 60) : null,
                'wait_minutes' => $ready ? (int) round($placed->diffInSeconds($ready) / 60) : null,
                // When each station finished its lines; null while one of them is still cooking
                'stations' => $order->items->groupBy('station')->map(fn ($lines) => $lines->contains(fn ($l) => $l->prepared_at === null) ? null : $lines->sortBy('prepared_at')->last()->prepared_at),
            ];
        });

        return view('admin.kds.history', ['rows' => $rows, 'date' => $date]);
    }

    /** When the order first had this status. */
    private function at(Order $order, string $status)
    {
        return $order->events->firstWhere('to_value', $status)?->created_at;
    }

    /** Orders still in the kitchen; for a station, only those with lines of that station. */
    private function kitchenOrders(?string $station)
    {
        return Order::query()
            ->whereIn('status', OrderStatus::IN_KITCHEN)
            ->when($station, fn ($q) => $q->whereHas('items', fn ($i) => $i->where('station', $station)))
            ->orderBy('created_at')->orderBy('id');
    }

    private function board(?string $station): array
    {
        $orders = $this->kitchenOrders($station)
            ->with(['items.variant', 'items.extras.extra', 'customer'])
            ->withExists(['events as is_changed' => fn ($q) => $q->where('type', 'edited')])
            ->get();

        return [
            'orders' => $orders->map(function (Order $o) use ($station) {
                $lines = $station ? $o->items->where('station', $station) : $o->items;

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'token_number' => $o->token_number,
                    'order_type' => $o->order_type,
                    'table_number' => $o->table_number,
                    'source' => $o->source,
                    'note' => $o->note,
                    'status' => $o->status,
                    'changed' => (bool) $o->is_changed,
                    'seconds_left' => CustomerWindow::secondsLeft($o),
                    'created_at_ts' => $o->created_at->timestamp,
                    'customer' => $o->customer?->name,
                    // This station has finished its part (the order may still wait for the other one)
                    'station_done' => $station !== null && $lines->isNotEmpty() && $lines->every(fn ($l) => $l->prepared_at !== null),
                    'items' => $lines->values()->map(fn ($item) => [
                        'quantity' => $item->quantity,
                        'name' => $item->display_name,
                        'variant' => $item->display_variant ?? $item->display_size,
                        'extras' => $item->extra_names ?: null,
                        'station' => $item->station,
                        'station_label' => Item::STATIONS[$item->station] ?? ucfirst((string) $item->station),
                        'done' => $item->prepared_at !== null,
                    ]),
                ];
            })->values(),
            'new_count' => $orders->whereIn('status', [OrderStatus::PENDING, OrderStatus::ACCEPTED])->count(),
            'preparing_count' => $orders->where('status', OrderStatus::PREPARING)->count(),
            'ready_count' => $orders->where('status', OrderStatus::READY)->count(),
        ];
    }
}
