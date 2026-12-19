<?php

namespace App\Services\Orders;

use App\Models\Coupon;
use Illuminate\Support\Collection;

/** What an order costs, worked out by the server from the menu. */
final class OrderQuote
{
    /**
     * @param  Collection<int, array{item: \App\Models\Item, variant: ?\App\Models\ItemVariant, add_ons: Collection, quantity: int, price: float, total: float}>  $lines
     */
    public function __construct(
        public readonly Collection $lines,
        public readonly float $subtotal,
        public readonly float $discount,
        public readonly ?Coupon $coupon = null,
    ) {
    }

    public function total(): float
    {
        return round($this->subtotal - $this->discount, 2);
    }

    /** One paisa of difference is rounding in the browser, not another price. */
    public function matches(mixed $shown): bool
    {
        return is_numeric($shown) && abs((float) $shown - $this->total()) < 0.011;
    }

    /** For the cart on the screen: the lines keep the order in which they were sent. */
    public function toArray(): array
    {
        return [
            'lines' => $this->lines->map(fn ($line) => ['price' => $line['price'], 'total' => $line['total']])->all(),
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'total' => $this->total(),
        ];
    }
}
