<?php

namespace App\Services\Menu;

use App\Models\Item;
use App\Models\ModifierGroup;
use Illuminate\Support\Collection;
use RuntimeException;

/** Checks the add-ons chosen for an order line against the item's groups. */
class ModifierRules
{
    /**
     * @param  iterable<int|string>  $optionIds
     * @return Collection<int, \App\Models\ModifierOption> the chosen options
     *
     * @throws RuntimeException with a message for the customer
     */
    public function check(Item $item, iterable $optionIds): Collection
    {
        $ids = collect($optionIds)->map(fn ($id) => (int) $id);
        if ($ids->duplicates()->isNotEmpty()) {
            throw new RuntimeException("The same add-on was chosen twice for '{$item->name}'.");
        }

        $chosen = collect();
        foreach ($item->modifierGroups()->with('options')->get() as $group) {
            $available = $group->options->where('is_available', true);
            $picked = $available->whereIn('id', $ids);

            if ($problem = self::violation($group, $available->count(), $picked->count())) {
                throw new RuntimeException("$problem for '{$item->name}'.");
            }
            $chosen = $chosen->concat($picked);
        }

        if ($chosen->count() !== $ids->count()) {
            throw new RuntimeException("An add-on chosen for '{$item->name}' is no longer available.");
        }

        return $chosen->values();
    }

    /** What is wrong with choosing $picked options of this group, or null. */
    public static function violation(ModifierGroup $group, int $available, int $picked): ?string
    {
        if ($picked < self::minimum($group, $available) || ($group->max_select !== null && $picked > $group->max_select)) {
            return "{$group->name}: {$group->rule_text}";
        }

        return null;
    }

    /** Never ask for more than what is left when options are sold out. */
    public static function minimum(ModifierGroup $group, int $available): int
    {
        return min($group->min_select, $available);
    }
}
