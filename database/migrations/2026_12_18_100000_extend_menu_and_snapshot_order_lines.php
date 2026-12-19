<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 menu (runs on the central DB and on every cafe DB):
 *  - categories / items: manual order, serving hours; items also get the
 *    veg/non-veg/egg mark, tags, prep time and kitchen station.
 *  - item_variants / item_extras: manual order, own availability, and soft
 *    deletes, so removing one never breaks an old order or a recipe.
 *  - order lines keep the names as sold: a rename does not change old bills.
 *
 * Additive only. Existing order lines get their names from the current menu.
 */
return new class extends Migration
{
    /** table => [column => definition] */
    private function columns(): array
    {
        $option = [
            'sort_order' => fn (Blueprint $t) => $t->unsignedInteger('sort_order')->default(0),
            'is_available' => fn (Blueprint $t) => $t->boolean('is_available')->default(true),
            'deleted_at' => fn (Blueprint $t) => $t->softDeletes(),
        ];
        $serving = [
            'sort_order' => fn (Blueprint $t) => $t->unsignedInteger('sort_order')->default(0),
            'available_from' => fn (Blueprint $t) => $t->time('available_from')->nullable(),
            'available_until' => fn (Blueprint $t) => $t->time('available_until')->nullable(),
        ];

        return [
            'categories' => $serving,
            'items' => $serving + [
                'food_type' => fn (Blueprint $t) => $t->string('food_type', 10)->nullable(),
                'tags' => fn (Blueprint $t) => $t->json('tags')->nullable(),
                'prep_minutes' => fn (Blueprint $t) => $t->unsignedSmallInteger('prep_minutes')->nullable(),
                'station' => fn (Blueprint $t) => $t->string('station', 20)->default('kitchen'),
            ],
            'item_variants' => $option,
            'item_extras' => $option,
            'order_items' => [
                'item_name' => fn (Blueprint $t) => $t->string('item_name')->nullable(),
                'variant_name' => fn (Blueprint $t) => $t->string('variant_name')->nullable(),
                'default_size' => fn (Blueprint $t) => $t->string('default_size')->nullable(),
            ],
            'order_item_extras' => [
                'name' => fn (Blueprint $t) => $t->string('name')->nullable(),
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $missing = array_filter($columns, fn ($name) => ! Schema::hasColumn($table, $name), ARRAY_FILTER_USE_KEY);
            if ($missing) {
                Schema::table($table, function (Blueprint $t) use ($missing) {
                    foreach ($missing as $add) {
                        $add($t);
                    }
                });
            }
        }

        if (Schema::hasTable('order_items')) {
            DB::table('order_items')->whereNull('item_name')->update([
                'item_name' => DB::raw('(SELECT i.name FROM items i WHERE i.id = order_items.item_id)'),
                'default_size' => DB::raw('(SELECT i.default_size FROM items i WHERE i.id = order_items.item_id)'),
                'variant_name' => DB::raw('(SELECT v.name FROM item_variants v WHERE v.id = order_items.item_variant_id)'),
            ]);
        }
        if (Schema::hasTable('order_item_extras')) {
            DB::table('order_item_extras')->whereNull('name')->update([
                'name' => DB::raw('(SELECT e.name FROM item_extras e WHERE e.id = order_item_extras.item_extra_id)'),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->columns() as $table => $columns) {
            $present = Schema::hasTable($table)
                ? array_values(array_filter(array_keys($columns), fn ($name) => Schema::hasColumn($table, $name)))
                : [];
            if ($present) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
            }
        }
    }
};
