<?php

namespace App\Http\Controllers;

use App\Authorization\Permissions;
use App\Authorization\RolePermissionSync;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles & Permissions screen (cp/roles): the store admin decides what each
 * staff role may do. Admin (owner) and Super Admin are fixed and not editable.
 */
class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::with('permissions')
            ->where('name', '!=', Permissions::SUPER_ADMIN)
            ->orderByRaw('name = ? DESC', [Permissions::ADMIN])
            ->orderBy('id')
            ->get();

        $userCounts = User::query()->selectRaw('role_id, COUNT(*) AS total')
            ->groupBy('role_id')->pluck('total', 'role_id');

        return view('admin.roles.index', [
            'roles' => $roles,
            'userCounts' => $userCounts,
            'groups' => Permissions::GROUPS,
            'builtInRoles' => array_keys(Permissions::DEFAULT_ROLES),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('roles', 'name'),
                Rule::notIn([Permissions::ADMIN, Permissions::SUPER_ADMIN]),
            ],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Permissions::all())],
        ]);

        $role = Role::create(['name' => trim($data['name']), 'guard_name' => RolePermissionSync::GUARD]);
        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" created.");
    }

    public function update(Request $request, $id)
    {
        $role = Role::findOrFail($id);
        $this->abortIfProtected($role);

        $isBuiltIn = array_key_exists($role->name, Permissions::DEFAULT_ROLES);

        $data = $request->validate([
            // Built-in roles keep their name (deploys look them up by name).
            'name' => $isBuiltIn ? ['nullable'] : [
                'required', 'string', 'max:50',
                Rule::unique('roles', 'name')->ignore($role->id),
                Rule::notIn([Permissions::ADMIN, Permissions::SUPER_ADMIN]),
            ],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Permissions::all())],
        ]);

        if (! $isBuiltIn) {
            $role->name = trim($data['name']);
            $role->save();
        }

        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('success', "Permissions for \"{$role->name}\" saved.");
    }

    public function destroy($id)
    {
        $role = Role::findOrFail($id);
        $this->abortIfProtected($role);

        if (array_key_exists($role->name, Permissions::DEFAULT_ROLES)) {
            return redirect()->route('roles.index')->with('error', "Built-in role \"{$role->name}\" cannot be deleted. Remove its permissions instead.");
        }

        if (User::withTrashed()->where('role_id', $role->id)->exists()) {
            return redirect()->route('roles.index')->with('error', "Role \"{$role->name}\" is assigned to staff. Move them to another role first.");
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" deleted.");
    }

    private function abortIfProtected(Role $role): void
    {
        if (Permissions::isProtectedRole($role->name)) {
            abort(403, "The {$role->name} role always has full access and cannot be changed.");
        }
    }
}
