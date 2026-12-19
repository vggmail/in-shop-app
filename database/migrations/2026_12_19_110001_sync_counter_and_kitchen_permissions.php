<?php

use App\Authorization\RolePermissionSync;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the permission to change items of an order (orders.edit) to every cafe's
 * database. Manager gets it by default; the store admin can change it on the Roles screen.
 * Safe to re-run; nothing that a store admin changed is undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        RolePermissionSync::run();
    }

    public function down(): void
    {
        // Data only: the permission stays in place.
    }
};
