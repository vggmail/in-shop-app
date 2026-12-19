<?php

use App\Services\Menu\FoodTypeGuess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Veg is the default food type. Items without a mark become Veg, except those
 * whose name or category clearly says meat, fish or egg. Marks that a cafe has
 * set itself are not touched. Cafes can change every mark on the item form.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'food_type')) {
            return;
        }
        $categories = DB::table('categories')->pluck('name', 'id');

        DB::table('items')->whereNull('food_type')->select('id', 'name', 'category_id')->get()
            ->groupBy(fn ($item) => FoodTypeGuess::for($item->name, $categories[$item->category_id] ?? null))
            ->each(fn ($items, $type) => $items->pluck('id')->chunk(500)
                ->each(fn ($ids) => DB::table('items')->whereIn('id', $ids)->update(['food_type' => $type])));
    }

    public function down(): void
    {
        // Data only: which items had no mark before is not recorded.
    }
};
