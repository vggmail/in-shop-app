<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Realtime\Etag;
use App\Services\Orders\ChangeNotAllowed;
use App\Services\Orders\CustomerWindow;
use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\OrderAccess;
use App\Services\Orders\OrderCancellation;
use App\Services\Orders\OrderEditor;
use App\Services\Orders\OrderPricer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** The order page of a customer: follow the order, and change or cancel it for 60 seconds. */
class CustomerOrderController extends Controller
{
    public function __construct(private OrderAccess $access)
    {
    }

    public function show(string $orderNumber)
    {
        $order = $this->access->find($orderNumber);
        if (! $order) {
            return self::unavailable();
        }
        $order->load(['items.item' => fn ($q) => $q->withTrashed(), 'items.variant', 'items.extras', 'customer']);

        return view('order-success', [
            'order' => $order,
            'secondsLeft' => CustomerWindow::secondsLeft($order),
            'canEdit' => CustomerWindow::canEdit($order),
        ]);
    }

    /** Polled by the order page and by the menu while it waits for an online payment. */
    public function status(Request $request, string $orderNumber)
    {
        $order = $this->access->find($orderNumber);
        if (! $order) {
            return response()->json(['status' => false], 404);
        }
        $data = ['status' => true, 'payment_status' => $order->payment_status, 'order_status' => $order->status, 'total' => (float) $order->grand_total];

        return Etag::json($request, json_encode($data), fn () => $data);
    }

    public function update(Request $request, string $orderNumber, OrderEditor $editor): JsonResponse
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:200',
            'items.*' => 'required|integer|min:0|max:'.OrderPricer::MAX_QUANTITY,
        ]);

        return $this->change($orderNumber, function (Order $order) use ($data, $editor) {
            $editor->setQuantities($order, array_map('intval', $data['items']), CustomerWindow::ensureCanEdit(...), 'Customer');

            return 'Your order has been changed.';
        });
    }

    public function cancel(string $orderNumber, OrderCancellation $cancellation): JsonResponse
    {
        return $this->change($orderNumber, function (Order $order) use ($cancellation) {
            $refund = $cancellation->cancel($order, 'Cancelled by the customer', true, CustomerWindow::ensureCanCancel(...), 'Customer')['refund'];

            return match ($refund['status'] ?? null) {
                true => 'Your order is cancelled. Your money will be refunded.',
                false => 'Your order is cancelled. Please ask our staff about your refund.',
                null => 'Your order is cancelled.',
            };
        });
    }

    private function change(string $orderNumber, callable $action): JsonResponse
    {
        $order = $this->access->find($orderNumber);
        if (! $order) {
            return response()->json(['status' => false, 'message' => 'Order not found.'], 404);
        }

        try {
            $message = $action($order);
        } catch (ChangeNotAllowed|InvalidStatusChange $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 409);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e; // a database error is not a message for a customer
            }

            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => $message, 'order_status' => $order->status, 'total' => (float) $order->grand_total]);
    }

    /** The same answer for "does not exist" and "not yours". */
    public static function unavailable()
    {
        return response()->view('table-unavailable', [
            'message' => 'This order can only be opened on the phone it was placed with. If you have an account, please log in and open "My Orders".',
            'link' => route('home'),
        ], 404);
    }
}
