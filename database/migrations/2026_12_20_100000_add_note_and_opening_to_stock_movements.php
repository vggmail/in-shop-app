<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 4.1: every change of ingredient stock is a row in stock_movements, so the
 * history adds up to the stock on hand.
 *
 * - Adds a note column to stock_movements.
 * - For ingredients that have no "Opening" row yet, writes the history that came
 *   before the ledger: each bar wastage as a "Wastage" row, and one "Opening" row
 *   that makes all rows add up to today's stock_quantity. Stock is not changed.
 *
 * Additive. Running it again changes nothing (ingredients with an Opening row are skipped).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_movements')) {
            return;
        }

        if (! Schema::hasColumn('stock_movements', 'note')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->string('note', 255)->nullable()->after('user_id');
            });
        }

        if (Schema::hasTable('ingredients')) {
            $this->backfill();
        }
    }

    /** Public so that a test can run it on data made without the ledger. */
    public function backfill(): void
    {
        $ingredients = DB::table('ingredients')->get(['id', 'stock_quantity', 'created_at']);

        foreach ($ingredients as $ingredient) {
            $done = DB::table('stock_movements')
                ->where('ingredient_id', $ingredient->id)
                ->where('reason', 'Opening')
                ->exists();
            if ($done) {
                continue;
            }

            DB::transaction(function () use ($ingredient) {
                if (Schema::hasTable('bar_wastages')) {
                    $wastages = DB::table('bar_wastages')->where('ingredient_id', $ingredient->id)->get();
                    foreach ($wastages as $wastage) {
                        DB::table('stock_movements')->insert([
                            'ingredient_id' => $ingredient->id,
                            'quantity' => round(-(float) $wastage->quantity, 3),
                            'reason' => 'Wastage',
                            'note' => trim($wastage->type.' '.($wastage->notes ?? '')),
                            'user_id' => $wastage->logged_by,
                            'created_at' => $wastage->created_at,
                        ]);
                    }
                }

                $recorded = (float) DB::table('stock_movements')->where('ingredient_id', $ingredient->id)->sum('quantity');
                $opening = round((float) $ingredient->stock_quantity - $recorded, 3);

                DB::table('stock_movements')->insert([
                    'ingredient_id' => $ingredient->id,
                    'quantity' => $opening,
                    'reason' => 'Opening',
                    'note' => 'Stock before history was recorded',
                    'created_at' => $ingredient->created_at ?? '1970-01-01 00:00:00',
                ]);
            });
        }
    }

    public function down(): void
    {
        // Keeps the history rows. Only the note column is removed.
        if (Schema::hasColumn('stock_movements', 'note')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->dropColumn('note');
            });
        }
    }
};
