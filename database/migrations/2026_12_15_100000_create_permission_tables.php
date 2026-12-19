<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spatie laravel-permission tables, adapted to this project:
 * the existing `roles` table is reused (gets `guard_name`), users keep
 * `role_id`, and existing role assignments are copied into model_has_roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Reuse the existing roles table.
        if (! Schema::hasColumn('roles', 'guard_name')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->string('guard_name')->default('web')->after('name');
            });
        }

        $hasDuplicateRoleNames = DB::table('roles')
            ->select('name', 'guard_name')->groupBy('name', 'guard_name')
            ->havingRaw('COUNT(*) > 1')->exists();
        $indexExists = collect(DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_name_guard_name_unique'"))->isNotEmpty();

        if (! $hasDuplicateRoleNames && ! $indexExists) {
            Schema::table('roles', function (Blueprint $table) {
                $table->unique(['name', 'guard_name']);
            });
        }

        // 2. Spatie tables.
        if (! Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (! Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
                $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
                $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_permission_model_type_primary');
            });
        }

        if (! Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type'], 'model_has_roles_model_id_model_type_index');
                $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
                $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_role_model_type_primary');
            });
        }

        if (! Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
                $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
                $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
                $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
            });
        }

        // 3. Copy existing users.role_id assignments (including soft-deleted users,
        //    so a restored account keeps its role).
        DB::statement(
            "INSERT IGNORE INTO model_has_roles (role_id, model_type, model_id)
             SELECT u.role_id, ?, u.id FROM users u INNER JOIN roles r ON r.id = u.role_id",
            [\App\Models\User::class]
        );

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');

        if (collect(DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_name_guard_name_unique'"))->isNotEmpty()) {
            Schema::table('roles', fn (Blueprint $table) => $table->dropUnique(['name', 'guard_name']));
        }
        if (Schema::hasColumn('roles', 'guard_name')) {
            Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('guard_name'));
        }
    }
};
