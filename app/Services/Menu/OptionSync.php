<?php

namespace App\Services\Menu;

use Illuminate\Database\Eloquent\Relations\HasMany;

class OptionSync
{
    /**
     * Make a list of sizes, extras or add-on options match the submitted rows.
     * Rows are updated in place, matched by id and then by name: past orders
     * and recipes refer to them by id. Removed ones are only soft-deleted.
     */
    public function sync(HasMany $relation, array $rows): void
    {
        $rows = array_values(array_filter($rows, fn ($r) => trim((string) ($r['name'] ?? '')) !== ''));
        $left = $relation->get()->keyBy('id');
        $matches = [];

        // Ids first, so a name typed in one row cannot claim another row's record
        foreach ($rows as $n => $row) {
            if ($found = $left->get((int) ($row['id'] ?? 0))) {
                $matches[$n] = $found;
                $left->forget($found->id);
            }
        }

        foreach ($rows as $n => $row) {
            $name = trim((string) $row['name']);
            $match = $matches[$n] ?? $left->first(fn ($o) => mb_strtolower($o->name) === mb_strtolower($name));
            $values = ['name' => $name, 'price' => $row['price'] ?? 0, 'sort_order' => $n];
            if (isset($row['is_available'])) {
                $values['is_available'] = (bool) $row['is_available'];
            }

            if ($match) {
                $match->update($values);
                $left->forget($match->id);
            } else {
                $relation->create($values);
            }
        }

        $left->each(fn ($removed) => $removed->delete());
    }
}
