<?php

namespace App\Services\Orders;

use App\Models\Item;
use App\Models\Order;
use App\Models\Tenant;

/**
 * GST on a bill. The cafe chooses: none, added on top of the menu prices, or
 * already included in them. An item can have its own rate (0 = no GST, such as
 * alcohol). A discount lowers the GST too.
 *
 * public/js/gst.js works out the same for the cart on the screen.
 */
class Gst
{
    public const MODES = [
        'none' => 'No GST on bills',
        'added' => 'Add GST on top of the menu prices',
        'included' => 'Menu prices already include GST',
    ];

    public readonly string $mode;

    private float $rate;

    public function __construct()
    {
        $cafe = app()->bound('tenant') ? app('tenant') : null;
        $this->mode = $cafe instanceof Tenant && isset(self::MODES[$cafe->gst_mode]) ? $cafe->gst_mode : 'none';
        $this->rate = $this->mode === 'none' ? 0.0 : (float) $cafe->gst_rate;
    }

    public function included(): bool
    {
        return $this->mode === 'included';
    }

    public function rateOf(Item $item): float
    {
        return $this->mode === 'none' ? 0.0 : (float) ($item->gst_rate ?? $this->rate);
    }

    /** @param  iterable<array|object>  $lines  each with total and gst_rate */
    public static function tax(iterable $lines, float $discount, bool $included): float
    {
        return round(array_sum(self::byRate($lines, $discount, $included)), 2);
    }

    /**
     * Lines for the bill: half of the GST goes to the centre, half to the state.
     *
     * @return list<array{label: string, amount: float}>
     */
    public static function billLines(Order $order): array
    {
        if ((float) $order->tax_amount <= 0) {
            return [];
        }
        $lines = [];
        foreach (self::byRate($order->items, (float) $order->discount_amount, (bool) $order->tax_included) as $rate => $tax) {
            foreach (['CGST', 'SGST'] as $name) {
                $lines[] = ['label' => ($order->tax_included ? 'Incl. ' : '').$name.' '.((float) $rate / 2).'%', 'amount' => round($tax / 2, 2)];
            }
        }

        return $lines;
    }

    /** What the screens need to show the same GST, see public/js/gst.js */
    public function forScreen(iterable $items): array
    {
        return [
            'mode' => $this->mode,
            'rate' => $this->rate,
            'items' => (object) ($this->mode === 'none' ? [] : collect($items)->whereNotNull('gst_rate')->mapWithKeys(fn ($i) => [$i->id => (float) $i->gst_rate])->all()),
        ];
    }

    /**
     * CGST and SGST must be the same amount, so the half is what gets rounded (gst.js: the same way).
     *
     * @return array<string, float> rate => GST
     */
    private static function byRate(iterable $lines, float $discount, bool $included): array
    {
        $lines = collect($lines);
        $subtotal = (float) $lines->sum(fn ($line) => (float) data_get($line, 'total'));
        if ($subtotal <= 0) {
            return [];
        }
        $share = max(0, 1 - $discount / $subtotal);

        return $lines->groupBy(fn ($line) => (string) (float) data_get($line, 'gst_rate'))
            ->filter(fn ($group, $rate) => (float) $rate > 0)
            ->map(fn ($group, $rate) => $group->sum(fn ($line) => (float) data_get($line, 'total')) * $share * (float) $rate / ($included ? 100 + (float) $rate : 100))
            ->map(fn ($tax) => 2 * floor($tax * 50 + 0.5 + 1e-6) / 100)
            ->all();
    }
}
