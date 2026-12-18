<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reusable add-on groups ("Milk: choose 1", "Toppings: up to 3") that can be
 * attached to many items. An item's own extras (item_extras) keep working.
 *
 * Additive only. An order line's add-on now comes from either table, so
 * order_item_extras.item_extra_id becomes nullable; existing rows are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modifier_groups')) {
            Schema::create('modifier_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->unsignedSmallInteger('min_select')->default(0);
                $table->unsignedSmallInteger('max_select')->nullable(); // null = no limit
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('modifier_options')) {
            Schema::create('modifier_options', function (Blueprint $table) {
                $table->id();
                $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->decimal('price', 10, 2)->default(0);
                $table->boolean('is_available')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('item_modifier_group') && Schema::hasTable('items')) {
            Schema::create('item_modifier_group', function (Blueprint $table) {
                $table->foreignId('item_id')->constrained()->cascadeOnDelete();
                $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
                $table->primary(['item_id', 'modifier_group_id']);
            });
        }

        if (Schema::hasTable('order_item_extras') && ! Schema::hasColumn('order_item_extras', 'modifier_option_id')) {
            Schema::table('order_item_extras', function (Blueprint $table) {
                $table->foreignId('modifier_option_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        if (Schema::hasTable('order_item_extras') && Schema::getConnection()->getDriverName() === 'mysql') {
            $table = Schema::getConnection()->getTablePrefix().'order_item_extras';
            DB::statement("ALTER TABLE `$table` MODIFY `item_extra_id` BIGINT UNSIGNED NULL");
        }
    }

    public function down(): void
    {
        // item_extra_id stays nullable: rows of group add-ons have no item_extra_id
        if (Schema::hasTable('order_item_extras') && Schema::hasColumn('order_item_extras', 'modifier_option_id')) {
            Schema::table('order_item_extras', function (Blueprint $table) {
                $table->dropConstrainedForeignId('modifier_option_id');
            });
        }
        Schema::dropIfExists('item_modifier_group');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
    }
};
