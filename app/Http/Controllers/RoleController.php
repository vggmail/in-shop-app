<?php

namespace App\Http\Controllers;

use App\Authorization\Permissions;
use App\Authorization\RolePermissionSync;
use App\Models\ActivityLog;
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

        ActivityLog::record('created', 'Role', $role->id, $role->name, $this->accessChanges([], $data['permissions'] ?? []));

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" created.")->with('open_role', $role->id);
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

        $changes = $this->accessChanges($role->permissions->pluck('name')->all(), $data['permissions'] ?? []);

        if (! $isBuiltIn) {
            if ($role->name !== trim($data['name'])) {
                $changes['name'] = ['old' => $role->name, 'new' => trim($data['name'])];
            }
            $role->name = trim($data['name']);
            $role->save();
        }

        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($changes) {
            ActivityLog::record('updated', 'Role', $role->id, $role->name, $changes);
        }

        return redirect()->route('roles.index')->with('success', "Permissions for \"{$role->name}\" saved.")->with('open_role', $role->id);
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

        ActivityLog::record('deleted', 'Role', $role->id, $role->name);
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" deleted.");
    }

    /** @return array<string, array{old: null, new: string}> for the activity log, in the words of the screen */
    private function accessChanges(array $before, array $after): array
    {
        $labels = array_merge(...array_values(Permissions::GROUPS));
        $say = fn (array $names) => ['old' => null, 'new' => implode('; ', array_map(fn ($n) => $labels[$n] ?? $n, $names))];

        return array_filter([
            'access_given' => ($given = array_diff($after, $before)) ? $say($given) : null,
            'access_removed' => ($removed = array_diff($before, $after)) ? $say($removed) : null,
        ]);
    }

    private function abortIfProtected(Role $role): void
    {
        if (Permissions::isProtectedRole($role->name)) {
            abort(403, "The {$role->name} role always has full access and cannot be changed.");
        }
    }
}
