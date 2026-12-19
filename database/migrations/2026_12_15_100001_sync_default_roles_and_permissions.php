<?php

use App\Authorization\RolePermissionSync;
use Illuminate\Database\Migrations\Migration;

/**
 * Creates the default roles (Manager, Cashier, Kitchen, Accountant, HR, Waiter)
 * and permissions in every database this runs on. Existing roles keep their
 * users; Admin gets every permission. Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        RolePermissionSync::run();
    }

    public function down(): void
    {
        // Data only; the permission tables migration's down() removes it.
    }
};
