<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which loader and no-photo picture the cafe's home page shows on its items. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['item_loader', 'item_placeholder'] as $column) {
            if (! Schema::hasColumn('tenants', $column)) {
                Schema::table('tenants', fn (Blueprint $table) => $table->string($column, 20)->default('random'));
            }
        }
    }

    public function down(): void
    {
        foreach (['item_loader', 'item_placeholder'] as $column) {
            if (Schema::hasColumn('tenants', $column)) {
                Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
