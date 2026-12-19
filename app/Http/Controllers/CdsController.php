<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Realtime\Etag;
use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\OrderStatus;
use App\Services\Orders\TableBill;
use App\Services\Orders\OrderWorkflow;
use App\Services\Payments\OrderPaymentRecorder;
use Illuminate\Http\Request;

/** Counter: what is coming, what can be handed over, what still has to be paid. */
class CdsController extends Controller
{
    public function index(TableBill $bills)
    {
        // Ready first: somebody is waiting for it
        $orders = Order::with('customer')->withSum('items as items_count', 'quantity')
            ->whereIn('status', OrderStatus::OPEN)
            ->orderByRaw("CASE status WHEN 'Ready' THEN 0 WHEN 'Served' THEN 2 ELSE 1 END")
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return view('admin.cds.index', ['orders' => $orders, 'tableBills' => $bills->groups()]);
    }

    /**
     * AJAX: accept a new order, hand it over, or close it.
     */
    public function handover(Request $request, $id, OrderWorkflow $workflow)
    {
        $data = $request->validate(['status' => 'nullable|in:Accepted,Served,Completed']);
        $order = Order::findOrFail($id);

        try {
            $workflow->move($order, $data['status'] ?? OrderStatus::SERVED);
        } catch (InvalidStatusChange $e) {
            return response()->json(['success' => false, 'status' => $e->from, 'message' => $e->getMessage()], 409);
        }

        return $this->state($order);
    }

    /**
     * AJAX: the customer paid at the counter.
     */
    public function markPaid($id, OrderPaymentRecorder $payments)
    {
        $order = Order::findOrFail($id);
        $payments->markPaid($order, ['method' => $order->payment_method, 'amount' => $order->grand_total]);

        return $this->state($order->fresh());
    }

    /** Counter: the bill of one table, all its unpaid orders at once. */
    public function tablePay(Request $request, TableBill $bills)
    {
        $data = $request->validate([
            'table_id' => 'required_without:table_number|nullable|integer',
            'table_number' => 'required_without:table_id|nullable|string|max:30',
            'method' => 'required|in:'.implode(',', TableBill::METHODS),
        ]);

        $orders = $bills->unpaid($data['table_id'] ?? null, $data['table_number'] ?? null);
        if ($orders->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Nothing to pay on this table. It may have been paid already.'], 409);
        }

        $result = $bills->settle($orders, $data['method']);

        return response()->json(['success' => true, 'orders' => $result['orders'], 'total' => $result['total']]);
    }

    /** Printable bill of a table: every open order on it, and what is still to pay. */
    public function tableBill(Request $request, TableBill $bills)
    {
        $data = $request->validate([
            'table_id' => 'required_without:table_number|nullable|integer',
            'table_number' => 'required_without:table_id|nullable|string|max:30',
        ]);

        $orders = $bills->openOrders($data['table_id'] ?? null, $data['table_number'] ?? null);
        abort_if($orders->isEmpty(), 404, 'No open orders on this table.');
        $label = $orders->first()->table?->label ?? 'Table '.$orders->first()->table_number;
        $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();

        return view('admin.cds.table_bill', [
            'orders' => $orders,
            'label' => $label,
            'tenant' => $tenant,
            'due' => round((float) $orders->where('payment_status', 'Pending')->sum('grand_total'), 2),
            'paid' => round((float) $orders->where('payment_status', 'Paid')->sum('grand_total'), 2),
        ]);
    }

    /**
     * AJAX: Poll for CDS updates.
     */
    public function poll(Request $request)
    {
        // Cheap fingerprint first: when nothing on this screen changed the
        // screen gets "304 Not Modified" and the orders are not loaded at all.
        $version = Etag::versionOf(
            Order::whereIn('status', OrderStatus::OPEN)->orderBy('id')->get(['id', 'status', 'payment_status', 'updated_at'])
        );

        return Etag::json($request, $version, function () {
            $orders = Order::whereIn('status', OrderStatus::OPEN)->orderBy('id')->get(['id', 'status', 'payment_status']);

            return [
                'orders' => $orders->map->only(['id', 'status', 'payment_status']),
                'preparing_count' => $orders->where('status', OrderStatus::PREPARING)->count(),
                'ready_count' => $orders->where('status', OrderStatus::READY)->count(),
            ];
        });
    }

    private function state(Order $order)
    {
        return response()->json(['success' => true, 'status' => $order->status, 'payment_status' => $order->payment_status, 'payment_method' => $order->payment_method]);
    }
}
