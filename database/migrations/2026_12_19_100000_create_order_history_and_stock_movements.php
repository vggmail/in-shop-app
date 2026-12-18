<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * order_events: who changed an order, when and why (placed, status, payment).
 * stock_movements: every quantity an order took or gave back, so a cancelled
 * order returns exactly what it used, even if the recipe changed since.
 *
 * Additive only: two new tables, nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_events')) {
            Schema::create('order_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->string('type', 20); // placed, status, payment
                $table->string('from_value', 50)->nullable();
                $table->string('to_value', 50)->nullable();
                $table->string('note')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('actor')->nullable(); // name at that moment: "Ravi", "Customer", "System"
                $table->timestamp('created_at')->nullable();
                $table->index(['order_id', 'id']);
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('item_id')->nullable();       // one of these two
                $table->unsignedBigInteger('ingredient_id')->nullable();
                $table->decimal('quantity', 15, 3);                      // negative = went out
                $table->string('reason', 50);
                $table->unsignedBigInteger('order_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index('order_id');
                $table->index(['item_id', 'created_at']);
                $table->index(['ingredient_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('order_events');
    }
};
