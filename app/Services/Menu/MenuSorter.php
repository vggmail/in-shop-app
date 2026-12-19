<?php

namespace App\Services\Menu;

use Illuminate\Support\Facades\DB;

class MenuSorter
{
    /**
     * Save the order of a list as it was dropped on the screen. Rows that the
     * screen did not know about (added meanwhile) go to the end.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    public function save(string $model, array $ids): void
    {
        DB::transaction(function () use ($model, $ids) {
            $current = $model::ordered()->lockForUpdate()->pluck('sort_order', 'id');
            $order = collect($ids)->map(fn ($id) => (int) $id)->unique()
                ->filter(fn ($id) => $current->has($id))
                ->concat($current->keys())->unique()->values();

            foreach ($order as $position => $id) {
                // Starts at 1: 0 means "never sorted by hand"
                if ((int) $current[$id] !== $position + 1) {
                    $model::query()->whereKey($id)->toBase()->update(['sort_order' => $position + 1]);
                }
            }
        });
    }
}
