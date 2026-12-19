<?php

namespace App\Services\Orders;

use App\Models\Coupon;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Services\Menu\ModifierRules;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Prices an order from the menu. The browser only says what is ordered and how
 * many; prices, discounts and totals it sends are never used.
 *
 * Also checks that everything can still be ordered. Problems are thrown with a
 * message for the customer.
 */
class OrderPricer
{
    public const MAX_QUANTITY = 999;

    public function __construct(private ModifierRules $modifierRules)
    {
    }

    /**
     * @param  array  $lines  item_id, variant_id, quantity, extras[{id|option_id}]
     * @param  bool  $storefront  ordered by a customer (menu hours apply), not by staff
     */
    public function quote(array $lines, bool $storefront, ?int $couponId = null): OrderQuote
    {
        if ($lines === []) {
            throw new RuntimeException('Please add at least one item.');
        }
        $items = Item::whereIn('id', array_column($lines, 'item_id'))->get()->keyBy('id');
        $ordered = [];

        $priced = collect(array_values($lines))->map(function (array $line) use ($items, $storefront, &$ordered) {
            $item = $items->get($line['item_id'] ?? 0);
            $quantity = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_QUANTITY]]);
            if ($quantity === false) {
                throw new RuntimeException('The quantity of '.($item ? "'{$item->name}'" : 'an item').' is not valid.');
            }

            // The same item can be on several lines (another size): together they need the stock
            $ordered[$item?->id] = ($ordered[$item?->id] ?? 0) + $quantity;
            if (! $item || $item->stock_quantity < $ordered[$item->id]) {
                throw new RuntimeException("Item '".($item ? $item->name : 'Unknown')."' is out of stock or insufficient quantity!");
            }
            if (! $item->is_available) {
                throw new RuntimeException("Item '{$item->name}' is marked sold out.");
            }
            if ($storefront && ! $item->isOnMenu()) {
                throw new RuntimeException("Sorry, '{$item->name}' is not available right now. Please remove it from your cart.");
            }

            $variant = $this->variant($item, $line['variant_id'] ?? null);
            $addOns = $this->addOns($item, $line['extras'] ?? []);
            $price = round(self::basePrice($item, $variant, $storefront) + $addOns->sum(fn ($a) => (float) $a->price), 2);

            return ['item' => $item, 'variant' => $variant, 'add_ons' => $addOns, 'quantity' => $quantity, 'price' => $price, 'total' => round($price * $quantity, 2)];
        });

        $subtotal = round($priced->sum('total'), 2);
        $coupon = $couponId ? $this->coupon($couponId, $subtotal) : null;

        return new OrderQuote($priced, $subtotal, $coupon ? $coupon->discountOn($subtotal) : 0.0, $coupon);
    }

    /**
     * What a size costs. This is the only place that decides it.
     *
     * OPEN DECISION (owner): the online menu shows a size as an extra amount on
     * top of the item, both POS screens show it as the full price. Until that is
     * settled each screen is charged exactly what it shows.
     */
    public static function basePrice(Item $item, ?ItemVariant $variant, bool $storefront): float
    {
        return match (true) {
            $variant === null => (float) $item->price,
            $storefront => (float) $item->price + (float) $variant->price,
            default => (float) $variant->price,
        };
    }

    /** A size taken off the menu while it sat in a cart is refused. */
    private function variant(Item $item, mixed $id): ?ItemVariant
    {
        if (empty($id)) {
            return null;
        }

        return $item->variants()->where('is_available', 1)->find($id)
            ?? throw new RuntimeException("The selected size of '{$item->name}' is no longer available.");
    }

    /** The item's own extras (id) and options of shared groups (option_id). */
    private function addOns(Item $item, array $chosen): Collection
    {
        [$options, $own] = collect($chosen)->partition(fn ($e) => ! empty($e['option_id']));
        $options = $this->modifierRules->check($item, $options->pluck('option_id'));

        $ids = $own->pluck('id')->unique();
        $extras = $ids->isEmpty() ? collect() : $item->extras()->where('is_available', 1)->whereIn('id', $ids)->get();
        if ($extras->count() !== $ids->count()) {
            throw new RuntimeException("An extra chosen for '{$item->name}' is no longer available.");
        }

        return $extras->concat($options);
    }

    private function coupon(int $id, float $subtotal): Coupon
    {
        $coupon = Coupon::where('status', 1)->find($id);
        if ($problem = $coupon ? $coupon->problemFor($subtotal) : 'Invalid or inactive coupon') {
            throw new RuntimeException($problem);
        }

        return $coupon;
    }
}
