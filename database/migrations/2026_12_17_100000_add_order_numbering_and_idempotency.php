<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Order safety (runs on the central DB and on every cafe DB):
 *  - order_sequences: one row per day, locked while an order is created, so
 *    order numbers (ORD-YYYYMMDD-0001) and token numbers never collide.
 *  - orders.idempotency_key / idempotency_hash: a retried or double-clicked
 *    submit returns the order already created instead of making a second one.
 *  - orders.updated_at index: lets live screens check "anything changed?" cheaply.
 *
 * Additive only: existing orders and their numbers are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_sequences')) {
            Schema::create('order_sequences', function (Blueprint $table) {
                $table->string('scope', 20);
                $table->date('period');
                $table->unsignedInteger('last_value')->default(0);
                $table->primary(['scope', 'period']);
            });
        }

        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('order_number');
            }
            if (! Schema::hasColumn('orders', 'idempotency_hash')) {
                $table->char('idempotency_hash', 64)->nullable()->after('idempotency_key');
            }
        });

        if (! $this->hasIndex('orders', 'orders_updated_at_index')) {
            Schema::table('orders', fn (Blueprint $table) => $table->index('updated_at'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            if ($this->hasIndex('orders', 'orders_updated_at_index')) {
                Schema::table('orders', fn (Blueprint $table) => $table->dropIndex('orders_updated_at_index'));
            }
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'idempotency_key')) {
                    $table->dropUnique(['idempotency_key']);
                    $table->dropColumn('idempotency_key');
                }
                if (Schema::hasColumn('orders', 'idempotency_hash')) {
                    $table->dropColumn('idempotency_hash');
                }
            });
        }

        Schema::dropIfExists('order_sequences');
    }

    private function hasIndex(string $table, string $index): bool
    {
        return collect(Schema::getConnection()->select('SHOW INDEX FROM `'.Schema::getConnection()->getTablePrefix().$table.'`'))
            ->contains(fn ($row) => $row->Key_name === $index);
    }
};
