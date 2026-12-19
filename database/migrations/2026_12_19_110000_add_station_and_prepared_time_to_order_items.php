<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each order line remembers the station that makes it (kitchen or bar), as it
 * was when the order was placed, and when that station finished it.
 * Additive only: two columns; old lines get their station from the menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'station')) {
                $table->string('station', 20)->default('kitchen');
            }
            if (! Schema::hasColumn('order_items', 'prepared_at')) {
                $table->timestamp('prepared_at')->nullable();
            }
        });

        DB::update("UPDATE order_items SET station = COALESCE((SELECT i.station FROM items i WHERE i.id = order_items.item_id), 'kitchen') WHERE item_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(array_values(array_filter(['station', 'prepared_at'], fn ($c) => Schema::hasColumn('order_items', $c))));
        });
    }
};
