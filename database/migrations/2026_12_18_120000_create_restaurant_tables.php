<?php

use App\Authorization\RolePermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real tables with seats, a reservation and a QR code each, instead of only the
 * number ranges in tenants.floor_plans. Orders get a link to their table;
 * orders.table_number stays (the name as printed on the bill).
 *
 * Additive only. The tables themselves are made from each cafe's floor plans by
 * App\Services\Tables\FloorPlanTables, after `tenants:migrate`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_tables')) {
            Schema::create('restaurant_tables', function (Blueprint $table) {
                $table->id();
                $table->string('name', 30); // "5", "T-5", "Window 2"
                $table->string('section', 60);
                $table->unsignedSmallInteger('seats')->default(4);
                $table->boolean('is_active')->default(true);
                $table->string('qr_token', 40)->unique(); // secret part of the QR link
                $table->timestamp('reserved_at')->nullable(); // set = reserved
                $table->string('reserved_for', 100)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
                $table->index('name');
            });
        }

        if (Schema::hasTable('orders') && ! Schema::hasColumn('orders', 'table_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreignId('table_id')->nullable()->after('table_number')->constrained('restaurant_tables')->nullOnDelete();
            });
        }

        // New permission "tables.manage"
        if (Schema::hasTable('permissions')) {
            RolePermissionSync::run();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'table_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropConstrainedForeignId('table_id');
            });
        }
        Schema::dropIfExists('restaurant_tables');
    }
};
