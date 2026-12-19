<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Realtime\Etag;
use App\Services\Orders\CustomerWindow;
use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\OrderStatus;
use App\Services\Orders\OrderWorkflow;
use Illuminate\Http\Request;

class KdsController extends Controller
{
    /**
     * Main KDS board view. The cards are drawn in the browser from the same
     * data the live sync sends, so an order always looks the same.
     */
    public function index()
    {
        return view('admin.kds.index', ['board' => $this->board()]);
    }

    /**
     * AJAX: Update order status from KDS board.
     */
    public function updateStatus(Request $request, $id, OrderWorkflow $workflow)
    {
        $data = $request->validate(['status' => 'required|in:Preparing,Ready,Served,Completed']);

        // The kitchen hands over; whether the order is complete depends on the bill.
        // ("Completed" is what a screen opened before this change still sends.)
        $to = $data['status'] === OrderStatus::COMPLETED ? OrderStatus::SERVED : $data['status'];
        $order = Order::findOrFail($id);

        try {
            $workflow->move($order, $to);
        } catch (InvalidStatusChange $e) {
            return response()->json(['success' => false, 'status' => $e->from, 'message' => $e->getMessage()], 409);
        }

        return response()->json(['success' => true, 'status' => $order->status]);
    }

    /**
     * AJAX: Poll for new/updated orders (for auto-refresh without full page reload).
     */
    public function poll(Request $request)
    {
        // Cheap fingerprint first: when nothing on this screen changed the
        // screen gets "304 Not Modified" and the orders are not loaded at all.
        $version = Etag::versionOf(
            Order::whereIn('status', OrderStatus::IN_KITCHEN)->orderBy('id')->get(['id', 'status', 'payment_status', 'grand_total', 'updated_at'])
        );

        return Etag::json($request, $version, fn () => $this->board());
    }

    private function board(): array
    {
        $orders = Order::with(['items.item', 'items.variant', 'items.extras.extra', 'customer'])
            ->withExists(['events as is_changed' => fn ($q) => $q->where('type', 'edited')])
            ->whereIn('status', OrderStatus::IN_KITCHEN)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return [
            'orders' => $orders->map(fn (Order $o) => [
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
                'items' => $o->items->map(fn ($item) => [
                    'quantity' => $item->quantity,
                    'name' => $item->display_name,
                    'variant' => $item->display_variant ?? $item->display_size,
                    'extras' => $item->extra_names ?: null,
                ]),
            ]),
            'new_count' => $orders->whereIn('status', [OrderStatus::PENDING, OrderStatus::ACCEPTED])->count(),
            'preparing_count' => $orders->where('status', OrderStatus::PREPARING)->count(),
            'ready_count' => $orders->where('status', OrderStatus::READY)->count(),
        ];
    }
}
