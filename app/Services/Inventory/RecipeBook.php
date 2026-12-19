<?php

namespace App\Services\Inventory;

use App\Models\ActivityLog;
use App\Models\AddonIngredient;
use App\Models\Item;
use App\Models\ItemIngredient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The recipe of an item and of its add-ons. Orders take these quantities out of stock (OrderStock). */
class RecipeBook
{
    /** @return array<string, string> "extra-5" => "Extra cheese", "option-9" => "Toppings: Olives" */
    public function addons(Item $item): array
    {
        $names = [];
        foreach ($item->extras as $extra) {
            $names["extra-{$extra->id}"] = $extra->name;
        }
        foreach ($item->modifierGroups()->with('options')->get() as $group) {
            foreach ($group->options as $option) {
                $names["option-{$option->id}"] = "{$group->name}: {$option->name}";
            }
        }

        return $names;
    }

    public function addonRecipe(Item $item): Collection
    {
        [$extras, $options] = $this->ids($item);

        return AddonIngredient::with('ingredient')
            ->where(fn ($q) => $q->whereIn('item_extra_id', $extras)->orWhereIn('modifier_option_id', $options))
            ->orderBy('id')->get();
    }

    /**
     * Replaces the recipe of the item and of its add-ons.
     *
     * @param  array<int, array{ingredient_id: int, variant_id?: ?int, quantity: float}>  $lines
     * @param  array<int, array{addon: string, ingredient_id: int, quantity: float}>  $addonLines
     */
    public function save(Item $item, array $lines, array $addonLines): void
    {
        DB::transaction(function () use ($item, $lines, $addonLines) {
            Item::whereKey($item->id)->lockForUpdate()->first(); // two people saving the same recipe: one after the other
            $before = $this->describe($item);

            ItemIngredient::where('item_id', $item->id)->delete();
            foreach ($lines as $line) {
                ItemIngredient::create([
                    'item_id' => $item->id, 'variant_id' => $line['variant_id'] ?? null,
                    'ingredient_id' => $line['ingredient_id'], 'quantity' => $line['quantity'],
                ]);
            }

            AddonIngredient::whereKey($this->addonRecipe($item)->modelKeys())->delete();
            foreach ($addonLines as $line) {
                [$kind, $id] = explode('-', $line['addon']);
                AddonIngredient::create([
                    $kind === 'extra' ? 'item_extra_id' : 'modifier_option_id' => (int) $id,
                    'ingredient_id' => $line['ingredient_id'], 'quantity' => $line['quantity'],
                ]);
            }

            $after = $this->describe($item);
            if ($before !== $after) {
                ActivityLog::record('updated', 'Recipe', $item->id, $item->name, ['recipe' => ['old' => $before ?: null, 'new' => $after ?: null]]);
            }
        });
    }

    /** The recipe in words, for the activity log. */
    private function describe(Item $item): string
    {
        $amount = fn ($line) => ($line->ingredient->name ?? 'Deleted ingredient').' '.(float) $line->quantity.' '.($line->ingredient->unit ?? '');
        $addons = $this->addons($item);

        return ItemIngredient::with('ingredient', 'variant')->where('item_id', $item->id)->orderBy('id')->get()
            ->map(fn ($line) => $amount($line).($line->variant ? " ({$line->variant->name})" : ''))
            ->concat($this->addonRecipe($item)->map(fn ($line) => ($addons[$line->addon_key] ?? 'Add-on').' '.$amount($line)))
            ->implode(', ');
    }

    /** @return array{0: int[], 1: int[]} ids of the item's own add-ons and of the shared options */
    private function ids(Item $item): array
    {
        $ids = fn (string $kind) => collect(array_keys($this->addons($item)))
            ->filter(fn ($key) => str_starts_with($key, $kind.'-'))->map(fn ($key) => (int) substr($key, strlen($kind) + 1))->values()->all();

        return [$ids('extra'), $ids('option')];
    }
}
