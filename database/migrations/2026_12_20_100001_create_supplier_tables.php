<?php

use App\Authorization\RolePermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 4.2: suppliers, their purchase bills (which put stock in), and the payments
 * made against each bill. Additive: four new tables and the suppliers.manage permission.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('contact_person')->nullable();
                $table->string('phone', 30)->nullable();
                $table->text('address')->nullable();
                $table->string('gst_number', 20)->nullable();
                $table->string('status', 10)->default('Active'); // Active, Inactive
                $table->timestamps();
                $table->index('status');
            });
        }

        if (! Schema::hasTable('supplier_invoices')) {
            Schema::create('supplier_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->string('invoice_number', 130); // up to 100 typed; a cancelled bill gets a suffix
                $table->date('invoice_date');
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('additional_charges', 15, 2)->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->decimal('paid_amount', 15, 2)->default(0);
                $table->string('status', 20)->default('Unpaid'); // Unpaid, Partly paid, Paid, Cancelled
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['supplier_id', 'invoice_number']);
                $table->index('invoice_date');
            });
        }

        if (! Schema::hasTable('supplier_invoice_items')) {
            Schema::create('supplier_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->decimal('quantity', 15, 3);
                $table->decimal('unit_price', 15, 2);
                $table->decimal('line_total', 15, 2);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('supplier_payments')) {
            Schema::create('supplier_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->restrictOnDelete();
                $table->decimal('amount', 15, 2);
                $table->date('paid_on');
                $table->string('method', 30);
                $table->string('reference', 100)->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes(); // a payment entered by mistake
                $table->index(['supplier_id', 'paid_on']);
            });
        }

        RolePermissionSync::run();
    }

    public function down(): void
    {
        // Keeps the bills and payments. Tables are only dropped by hand, after a backup.
    }
};
