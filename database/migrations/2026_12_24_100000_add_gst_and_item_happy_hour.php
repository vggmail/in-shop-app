<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GST: a setting of the cafe, an own rate per item, and what was charged on
 * each order. Happy hour: a switch per item. Additive only; GST and the happy
 * hour switch start off, so nothing changes for a cafe until it sets them.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'tenants' => ['gst_mode', 'gst_rate'],
        'items' => ['gst_rate', 'happy_hour'],
        'orders' => ['tax_amount', 'tax_included'],
        'order_items' => ['gst_rate'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $missing = array_filter($columns, fn ($c) => ! Schema::hasColumn($name, $c));
            Schema::table($name, function (Blueprint $table) use ($name, $missing) {
                foreach ($missing as $column) {
                    match ("$name.$column") {
                        'tenants.gst_mode' => $table->string('gst_mode', 10)->default('none'), // none, added, included
                        'tenants.gst_rate' => $table->decimal('gst_rate', 5, 2)->default(5),
                        'items.gst_rate' => $table->decimal('gst_rate', 5, 2)->nullable(), // null: the cafe's rate
                        'items.happy_hour' => $table->boolean('happy_hour')->default(false),
                        'orders.tax_amount' => $table->decimal('tax_amount', 15, 2)->default(0),
                        'orders.tax_included' => $table->boolean('tax_included')->default(false),
                        'order_items.gst_rate' => $table->decimal('gst_rate', 5, 2)->default(0), // as sold
                    };
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $present = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($name, $c)));
            if ($present) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn($present));
            }
        }
    }
};
