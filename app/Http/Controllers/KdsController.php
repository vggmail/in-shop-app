<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;

class KdsController extends Controller
{
    // Statuses that should appear on the KDS
    private const KDS_STATUSES = ['Preparing', 'Ready'];

    /**
     * Main KDS board view.
     */
    public function index()
    {
        $orders = Order::with(['items.item', 'items.variant', 'items.extras.extra', 'customer'])
            ->whereIn('status', self::KDS_STATUSES)
            ->where('status', '!=', 'Pending Payment')
            ->orderBy('created_at', 'asc')
            ->get();

        return view('admin.kds.index', compact('orders'));
    }

    /**
     * AJAX: Update order status from KDS board.
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Preparing,Ready,Completed'
        ]);

        $order = Order::findOrFail($id);
        $order->status = $request->status;
        $order->save();

        return response()->json(['success' => true, 'status' => $order->status]);
    }

    /**
     * AJAX: Poll for new/updated orders (for auto-refresh without full page reload).
     */
    public function poll(\Illuminate\Http\Request $request)
    {
        // Cheap fingerprint first: when nothing on this screen changed the
        // screen gets "304 Not Modified" and the orders are not loaded at all.
        $version = \App\Realtime\Etag::versionOf(
            Order::whereIn('status', self::KDS_STATUSES)
                ->where('status', '!=', 'Pending Payment')
                ->orderBy('id')
                ->get(['id', 'status', 'payment_status', 'updated_at'])
        );

        return \App\Realtime\Etag::json($request, $version, fn () => $this->pollPayload());
    }

    private function pollPayload(): array
    {
        $orders = Order::with(['items.item', 'items.variant', 'items.extras.extra', 'customer'])
            ->whereIn('status', self::KDS_STATUSES)
            ->where('status', '!=', 'Pending Payment')
            ->orderBy('created_at', 'asc')
            ->get();

        $preparingCount = $orders->where('status', 'Preparing')->count();
        $readyCount     = $orders->where('status', 'Ready')->count();

        $formatted = $orders->map(function (Order $o) {
            return [
                'id'            => $o->id,
                'order_number'  => $o->order_number,
                'token_number'  => $o->token_number,
                'order_type'    => $o->order_type,
                'table_number'  => $o->table_number,
                'source'        => $o->source,
                'note'          => $o->note,
                'status'        => $o->status,
                'created_at_ts' => $o->created_at->timestamp,
                'customer'      => $o->customer?->name,
                'items'         => $o->items->map(function ($item) {
                    return [
                        'quantity' => $item->quantity,
                        'name'     => $item->display_name,
                        'variant'  => $item->display_variant,
                        'extras'   => $item->extra_names ?: null,
                    ];
                }),
            ];
        });

        return [
            'orders'          => $formatted,
            'preparing_count' => $preparingCount,
            'ready_count'     => $readyCount,
        ];
    }
}
