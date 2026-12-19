<?php

namespace App\Services\Orders;

use App\Models\AddonIngredient;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\ItemIngredient;
use App\Models\Order;
use App\Models\StockMovement;
use App\Services\Inventory\StockLedger;
use Illuminate\Support\Collection;

/**
 * Stock used by an order: its items, their recipes and the recipes of its add-ons. Every change is written down in stock_movements, so
 * giving back (cancelled, not paid) or taking again (paid after all) always
 * follows from what is still out, and doing it twice changes nothing.
 *
 * Call inside the transaction that has the order locked or is creating it.
 */
class OrderStock
{
    public const SOLD = 'Order';

    /** Takes the items of the order and the ingredients of their recipes. */
    public function take(Order $order): void
    {
        foreach ($this->used($order) as $use) {
            $this->move($order, $use, self::SOLD);
        }
    }

    /** Before the lines of an order change: write down what it used so far (see balance()). */
    public function prepare(Order $order): void
    {
        $this->balance($order);
    }

    /** The lines were changed: take or give back the difference. */
    public function follow(Order $order): void
    {
        $sold = $this->sum(StockMovement::where('order_id', $order->id)->where('reason', self::SOLD)->get());
        $used = $this->sum(collect($this->used($order))->map(fn ($use) => (object) $use));

        foreach ($sold->keys()->merge($used->keys())->unique() as $key) {
            $change = round(($used[$key]['quantity'] ?? 0) - ($sold[$key]['quantity'] ?? 0), 3);
            if ($change != 0) {
                $this->move($order, ['quantity' => $change] + ($used[$key] ?? $sold[$key]), self::SOLD);
            }
        }
    }

    /** Gives back whatever this order still holds. */
    public function giveBack(Order $order, string $reason): void
    {
        foreach ($this->balance($order) as $use) {
            if ($use['quantity'] < 0) {
                $this->move($order, ['quantity' => -$use['quantity']] + $use, $reason);
            }
        }
    }

    /** Takes again what was given back. */
    public function takeAgain(Order $order, string $reason): void
    {
        $balance = $this->balance($order);
        $sold = $this->sum(StockMovement::where('order_id', $order->id)->where('reason', self::SOLD)->get());

        foreach ($sold as $key => $use) {
            $missing = round($use['quantity'] - $balance[$key]['quantity'], 3);
            if ($missing < 0) {
                $this->move($order, ['quantity' => $missing] + $use, $reason);
            }
        }
    }

    /** @return Collection<string, array> item/ingredient => quantity still out (negative) */
    private function balance(Order $order): Collection
    {
        $movements = StockMovement::where('order_id', $order->id)->get();
        if ($movements->isEmpty()) {
            // Ordered before movements were recorded: the stock did go out, only the note is missing
            foreach ($this->used($order) as $use) {
                $movements->push($this->record($order, $use, self::SOLD));
                // The opening stock was worked out without this order, so it was this much higher:
                // the history of an ingredient must keep adding up to its stock on hand.
                if ($use['ingredient_id']) {
                    StockMovement::where('ingredient_id', $use['ingredient_id'])->where('reason', StockLedger::OPENING)
                        ->orderBy('id')->limit(1)->decrement('quantity', $use['quantity']);
                }
            }
        }

        return $this->sum($movements);
    }

    private function sum(Collection $movements): Collection
    {
        return $movements->groupBy(fn ($m) => "{$m->item_id}-{$m->ingredient_id}")->map(fn ($group) => [
            'item_id' => $group[0]->item_id,
            'ingredient_id' => $group[0]->ingredient_id,
            'quantity' => round($group->sum('quantity'), 3),
        ]);
    }

    /** @return array<int, array> what the order lines use, as negative quantities */
    private function used(Order $order): array
    {
        $uses = [];
        foreach ($order->items()->with('extras')->get() as $line) {
            if (! $line->item_id) {
                continue;
            }
            $uses[] = ['item_id' => $line->item_id, 'ingredient_id' => null, 'quantity' => -$line->quantity];

            $recipe = ItemIngredient::where('item_id', $line->item_id)
                ->where(fn ($q) => $q->whereNull('variant_id')->orWhere('variant_id', $line->item_variant_id))
                ->get();
            foreach ($recipe as $part) {
                $uses[] = ['item_id' => null, 'ingredient_id' => $part->ingredient_id, 'quantity' => -round($part->quantity * $line->quantity, 3)];
            }

            foreach ($line->extras as $addOn) {
                $parts = match (true) {
                    (bool) $addOn->item_extra_id => AddonIngredient::where('item_extra_id', $addOn->item_extra_id)->get(),
                    (bool) $addOn->modifier_option_id => AddonIngredient::where('modifier_option_id', $addOn->modifier_option_id)->get(),
                    default => [],
                };
                foreach ($parts as $part) {
                    $uses[] = ['item_id' => null, 'ingredient_id' => $part->ingredient_id, 'quantity' => -round($part->quantity * $line->quantity, 3)];
                }
            }
        }

        return $uses;
    }

    private function move(Order $order, array $use, string $reason): void
    {
        $row = $use['item_id'] ? Item::withTrashed()->whereKey($use['item_id']) : Ingredient::withTrashed()->whereKey($use['ingredient_id']);
        $row->increment('stock_quantity', $use['quantity']);

        $this->record($order, $use, $reason);
    }

    private function record(Order $order, array $use, string $reason): StockMovement
    {
        return StockMovement::create([
            'item_id' => $use['item_id'],
            'ingredient_id' => $use['ingredient_id'],
            'quantity' => $use['quantity'],
            'reason' => $reason,
            'order_id' => $order->id,
            'user_id' => auth()->id(),
        ]);
    }
}
