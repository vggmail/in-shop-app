<?php

namespace App\Services\Orders;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItemExtra;
use App\Models\Payment;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Changes the quantities of a placed order: totals, stock, payment and history follow. */
class OrderEditor
{
    public function __construct(private OrderSequence $sequence, private OrderStock $stock)
    {
    }

    /**
     * @param  array<int, int>  $quantities  order line id => new quantity, 0 removes the line
     * @param  Closure(Order): void|null  $check  may this order be changed? Runs with the order locked
     * @return bool  false when nothing was different
     */
    public function setQuantities(Order $order, array $quantities, ?Closure $check = null, ?string $actor = null): bool
    {
        return DB::transaction(function () use ($order, $quantities, $check, $actor) {
            $this->sequence->lock(); // new orders wait, so the stock below cannot be sold meanwhile
            $fresh = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $check && $check($fresh);

            $lines = $fresh->items()->get()->keyBy('id');
            if (array_diff_key($quantities, $lines->all())) {
                throw new RuntimeException('This order has changed in the meantime. Please open it again.');
            }
            $changes = $lines->filter(fn ($line) => isset($quantities[$line->id]) && $quantities[$line->id] !== $line->quantity);
            if ($changes->isEmpty()) {
                return false;
            }
            if ($lines->every(fn ($line) => ($quantities[$line->id] ?? $line->quantity) === 0)) {
                throw new RuntimeException('To remove every item, please cancel the order.');
            }
            $this->checkStock($changes, $quantities);
            $this->stock->prepare($fresh);

            $note = [];
            foreach ($changes as $line) {
                $new = $quantities[$line->id];
                $note[] = trim($line->display_name.' '.($line->display_variant ?? '')).': '.$line->quantity.' → '.($new ?: 'removed');
                if ($new === 0) {
                    OrderItemExtra::where('order_item_id', $line->id)->delete();
                    $line->delete();
                } else {
                    $line->update(['quantity' => $new, 'total' => round($line->price * $new, 2)]); // at the price it was ordered for
                }
            }

            $this->updateTotals($fresh);
            $this->stock->follow($fresh);
            OrderEvent::log($fresh, 'edited', null, null, implode(', ', $note), $actor);
            $order->setRawAttributes($fresh->getAttributes(), true)->unsetRelations();

            return true;
        }, 3);
    }

    /** Only what is added has to be available. */
    private function checkStock(Collection $changes, array $quantities): void
    {
        $added = $changes->groupBy('item_id')->map(fn ($lines) => $lines->sum(fn ($line) => $quantities[$line->id] - $line->quantity))->filter(fn ($n) => $n > 0);
        $items = Item::whereIn('id', $added->keys())->get()->keyBy('id');

        foreach ($added as $id => $more) {
            $item = $items->get($id);
            if (! $item || ! $item->is_available || ! $item->isOnMenu() || $item->stock_quantity < $more) {
                throw new RuntimeException("Sorry, there is not enough of '".($item->name ?? 'this item')."' left.");
            }
        }
    }

    private function updateTotals(Order $order): void
    {
        $before = (float) $order->grand_total;
        $subtotal = round((float) $order->items()->sum('total'), 2);
        $coupon = $order->coupon_id ? \App\Models\Coupon::find($order->coupon_id) : null;
        $discount = $coupon && ! $coupon->problemFor($subtotal) ? $coupon->discountOn($subtotal) : 0.0;

        $order->total_amount = $subtotal;
        $order->discount_amount = $discount;
        $order->tax_amount = Gst::tax($order->items()->get(['id', 'total', 'gst_rate']), $discount, (bool) $order->tax_included); // at the rates of the order
        $order->grand_total = round($subtotal - $discount + ($order->tax_included ? 0 : $order->tax_amount), 2);
        $order->save();
        $order->touch(); // the kitchen screen looks at the time of the last change

        Payment::where('order_id', $order->id)->where('status', 'Pending')->update(['amount' => $order->grand_total]);
        if ($order->customer_id) {
            Customer::withTrashed()->whereKey($order->customer_id)->increment('total_spending', $order->grand_total - $before);
        }
    }
}
