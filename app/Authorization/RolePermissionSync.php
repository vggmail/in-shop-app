<?php

namespace App\Authorization;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Brings the current (tenant) database in line with the Permissions catalogue.
 *
 * Idempotent and safe to run on every deploy:
 *  - creates missing permissions and built-in roles;
 *  - a NEW role gets its default permissions;
 *  - an EXISTING role only gets defaults for permissions that did not exist
 *    before this run, so permissions the store admin removed stay removed;
 *  - Admin always holds every permission;
 *  - never deletes roles, permissions or assignments.
 */
final class RolePermissionSync
{
    public const GUARD = 'web';

    public static function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        DB::transaction(function () {
            $existing = Permission::query()->where('guard_name', self::GUARD)->pluck('name')->all();
            $new = array_values(array_diff(Permissions::all(), $existing));

            foreach ($new as $name) {
                Permission::create(['name' => $name, 'guard_name' => self::GUARD]);
            }

            foreach (array_keys(Permissions::DEFAULT_ROLES) as $roleName) {
                $role = Role::query()->where('name', $roleName)->first();
                $created = false;

                if (! $role) {
                    $role = Role::create(['name' => $roleName, 'guard_name' => self::GUARD]);
                    $created = true;
                }

                $defaults = Permissions::defaultsFor($roleName);

                if ($roleName === Permissions::ADMIN) {
                    $role->givePermissionTo(Permissions::all());
                } elseif ($created) {
                    $role->givePermissionTo($defaults);
                } else {
                    $role->givePermissionTo(array_values(array_intersect($defaults, $new)));
                }
            }
        });

        $registrar->forgetCachedPermissions();
    }
}
