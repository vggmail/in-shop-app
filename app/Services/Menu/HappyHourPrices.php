<?php

namespace App\Services\Menu;

use App\Models\HappyHour;
use App\Models\Item;

/**
 * Happy hour takes its percentage off the items that have the switch on, and off
 * their sizes. Add-ons keep their price.
 */
class HappyHourPrices
{
    /** The happy hour of this moment; with several at once the best one for the customer. */
    public static function running(): ?HappyHour
    {
        $cafe = app()->bound('tenant') ? app('tenant') : null;
        if ($cafe && ! $cafe->isMenuEnabled('bar')) {
            return null; // the cafe could not see it or switch it off
        }

        return HappyHour::where('is_active', true)->get()->filter->isActiveNow()->sortByDesc('discount_percent')->first();
    }

    public static function price(Item $item, float $price, ?HappyHour $running): float
    {
        return $running && $item->happy_hour ? round($price * (100 - (float) $running->discount_percent) / 100, 2) : $price;
    }

    /**
     * Puts the prices of this moment on items that are only shown, never saved.
     * The usual price goes to `mrp`, which the screens show crossed out.
     */
    public static function show(iterable $items, ?HappyHour $running): void
    {
        if (! $running || $running->discount_percent <= 0) {
            return;
        }
        foreach ($items as $item) {
            if (! $item->happy_hour) {
                continue;
            }
            $item->mrp = max((float) $item->mrp, (float) $item->price);
            $item->price = self::price($item, (float) $item->price, $running);
            $item->on_happy_hour = true;
            foreach ($item->variants as $variant) {
                $variant->price = self::price($item, (float) $variant->price, $running);
            }
        }
    }
}
