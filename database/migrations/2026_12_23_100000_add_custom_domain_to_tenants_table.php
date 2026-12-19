<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cafe's own domain, e.g. mycafe.com. It opens the cafe in addition to its subdomain. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenants', 'custom_domain')) {
            Schema::table('tenants', fn (Blueprint $table) => $table->string('custom_domain', 190)->nullable()->unique());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenants', 'custom_domain')) {
            Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('custom_domain'));
        }
    }
};
