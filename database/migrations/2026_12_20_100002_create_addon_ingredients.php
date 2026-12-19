<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 4.3: recipes of add-ons ("Extra shot" uses 10 gm coffee). One of item_extra_id
 * (an item's own add-on) or modifier_option_id (an option of a shared group) is set.
 * Additive: one new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('addon_ingredients')) {
            Schema::create('addon_ingredients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('item_extra_id')->nullable()->constrained('item_extras')->cascadeOnDelete();
                $table->foreignId('modifier_option_id')->nullable()->constrained('modifier_options')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('quantity', 15, 3);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_ingredients');
    }
};
