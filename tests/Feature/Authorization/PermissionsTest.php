<?php

namespace Tests\Feature\Authorization;

use App\Authorization\Permissions;
use App\Authorization\RolePermissionSync;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role_id' => Role::findByName($role)->id]);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl($this->cafe, $path);
    }

    // ---------------------------------------------------------------- catalogue & sync

    public function test_every_permission_used_by_a_route_exists_in_the_catalogue(): void
    {
        $used = collect(Route::getRoutes()->getRoutes())
            ->flatMap(fn ($route) => $route->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))
            ->flatMap(fn ($m) => explode('|', substr($m, strlen('permission:'))))
            ->unique()->values();

        $this->assertNotEmpty($used);
        foreach ($used as $permission) {
            $this->assertContains($permission, Permissions::all(), "Route uses unknown permission '{$permission}'");
        }
    }

    public function test_sync_creates_default_roles_and_admin_gets_everything(): void
    {
        foreach (array_keys(Permissions::DEFAULT_ROLES) as $role) {
            $this->assertNotNull(Role::where('name', $role)->first(), "Missing role {$role}");
        }

        $this->assertEqualsCanonicalizing(Permissions::all(), Permission::pluck('name')->all());
        $this->assertEqualsCanonicalizing(Permissions::all(), Role::findByName('Admin')->permissions->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['kds.view', 'kds.update'], Role::findByName('Kitchen')->permissions->pluck('name')->all());
    }

    public function test_sync_never_undoes_the_store_admins_changes(): void
    {
        Role::findByName('Cashier')->revokePermissionTo('pos.use');

        RolePermissionSync::run();
        RolePermissionSync::run();

        $this->assertFalse(Role::findByName('Cashier')->hasPermissionTo('pos.use'));
    }

    public function test_a_permission_added_by_a_later_release_is_granted_to_its_default_roles(): void
    {
        // Simulate a database from before "reports.view" existed.
        Permission::findByName('reports.view')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        RolePermissionSync::run();

        $this->assertTrue(Role::findByName('Manager')->hasPermissionTo('reports.view'));
        $this->assertTrue(Role::findByName('Accountant')->hasPermissionTo('reports.view'));
        $this->assertFalse(Role::findByName('Cashier')->hasPermissionTo('reports.view'));
    }

    public function test_existing_role_assignments_are_copied_by_the_migration(): void
    {
        $cashier = $this->staff('Cashier');
        DB::table('model_has_roles')->delete(); // as before the migration existed

        $migration = require database_path('migrations/2026_12_15_100000_create_permission_tables.php');
        $migration->up(); // idempotent: safe on an already-migrated database

        $this->assertTrue($cashier->fresh()->hasRole('Cashier'));
    }

    // ---------------------------------------------------------------- role_id <-> Spatie

    public function test_role_id_is_kept_in_sync_with_spatie_roles(): void
    {
        $user = $this->staff('Cashier');
        $this->assertTrue($user->hasRole('Cashier'));

        $user->update(['role_id' => Role::findByName('Kitchen')->id]);
        $user = $user->fresh();

        $this->assertTrue($user->hasRole('Kitchen'));
        $this->assertFalse($user->hasRole('Cashier'));
    }

    /** SuperAdminController / signup create the owner with User::on('tenant') while the default connection is central. */
    public function test_user_created_on_tenant_connection_from_central_context_gets_role_in_tenant_db(): void
    {
        $adminRoleId = Role::findByName('Admin')->id;
        DB::setDefaultConnection('mysql');

        $user = User::on('tenant')->create([
            'name' => 'Owner', 'email' => 'owner@cafea.test', 'password' => 'secret123', 'role_id' => $adminRoleId,
        ]);

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertTrue(
            DB::connection('tenant')->table('model_has_roles')
                ->where(['model_id' => $user->id, 'role_id' => $adminRoleId])->exists()
        );
    }

    // ---------------------------------------------------------------- default access matrix

    public function test_cashier_can_handle_orders_but_not_menu_reports_or_settings(): void
    {
        $cashier = $this->staff('Cashier');

        $this->actingAs($cashier)->get($this->url('/cp/orders'))->assertOk();
        $this->actingAs($cashier)->get($this->url('/cp/pos'))->assertRedirect(); // allowed; asks to open a shift first

        foreach (['/cp/items', '/cp/categories', '/cp/reports', '/cp/expenses', '/cp/settings', '/cp/roles', '/cp/kds'] as $path) {
            $this->actingAs($cashier)->get($this->url($path))->assertForbidden();
        }
    }

    public function test_kitchen_only_reaches_the_kitchen_display_and_lands_there(): void
    {
        $kitchen = $this->staff('Kitchen');

        $this->actingAs($kitchen)->get($this->url('/cp/kds'))->assertOk();
        $this->actingAs($kitchen)->get($this->url('/cp/dashboard'))->assertRedirect(route('kds.index'));

        foreach (['/cp/orders', '/cp/pos', '/cp/payments', '/cp/items', '/cp/customers'] as $path) {
            $this->actingAs($kitchen)->get($this->url($path))->assertForbidden();
        }
    }

    public function test_accountant_sees_finance_but_cannot_take_orders(): void
    {
        $accountant = $this->staff('Accountant');

        $this->actingAs($accountant)->get($this->url('/cp/reports'))->assertOk();
        $this->actingAs($accountant)->get($this->url('/cp/payments'))->assertOk();

        foreach (['/cp/pos', '/cp/kds', '/cp/items', '/cp/settings'] as $path) {
            $this->actingAs($accountant)->get($this->url($path))->assertForbidden();
        }
    }

    public function test_admin_can_open_everything_including_roles(): void
    {
        $admin = $this->staff('Admin');

        foreach (['/cp/dashboard', '/cp/items', '/cp/reports', '/cp/roles', '/cp/users', '/cp/settings', '/cp/kds'] as $path) {
            $this->actingAs($admin)->get($this->url($path))->assertOk();
        }
    }

    public function test_sidebar_only_shows_links_the_user_may_open(): void
    {
        $cashier = $this->staff('Cashier');

        $this->actingAs($cashier)->get($this->url('/cp/orders'))
            ->assertOk()
            ->assertSee('POS Screen')
            ->assertDontSee('Store Settings')
            ->assertDontSee('Roles &amp; Permissions', false)
            ->assertDontSee('Menu Items')
            ->assertDontSee('/cp/reports', false); // the link; "Reports" is also a sidebar section label
    }

    // ---------------------------------------------------------------- roles screen

    public function test_store_admin_changes_take_effect_immediately(): void
    {
        $admin = $this->staff('Admin');
        $cashier = $this->staff('Cashier');
        $cashierRole = Role::findByName('Cashier');

        $this->actingAs($cashier)->get($this->url('/cp/orders'))->assertOk();

        $remaining = array_values(array_diff($cashierRole->permissions->pluck('name')->all(), ['orders.view']));
        $this->actingAs($admin)
            ->put($this->url("/cp/roles/{$cashierRole->id}"), ['permissions' => $remaining])
            ->assertRedirect(route('roles.index'));

        $this->actingAs($cashier->fresh())->get($this->url('/cp/orders'))->assertForbidden();
    }

    public function test_admin_can_create_and_delete_a_custom_role(): void
    {
        $admin = $this->staff('Admin');

        $this->actingAs($admin)->post($this->url('/cp/roles'), [
            'name' => 'Shift Supervisor',
            'permissions' => ['orders.view', 'orders.cancel'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::findByName('Shift Supervisor');
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.cancel'], $role->permissions->pluck('name')->all());

        $this->actingAs($admin)->delete($this->url("/cp/roles/{$role->id}"))->assertRedirect(route('roles.index'));
        $this->assertNull(Role::where('name', 'Shift Supervisor')->first());
    }

    public function test_unknown_permission_names_are_rejected(): void
    {
        $this->actingAs($this->staff('Admin'))
            ->post($this->url('/cp/roles'), ['name' => 'Hacker', 'permissions' => ['tenants.delete_everything']])
            ->assertSessionHasErrors('permissions.0');

        $this->assertNull(Role::where('name', 'Hacker')->first());
    }

    public function test_admin_role_cannot_be_edited_and_built_in_or_used_roles_cannot_be_deleted(): void
    {
        $admin = $this->staff('Admin');

        $this->actingAs($admin)->put($this->url('/cp/roles/'.Role::findByName('Admin')->id), ['permissions' => []])
            ->assertForbidden();

        $this->actingAs($admin)->delete($this->url('/cp/roles/'.Role::findByName('Cashier')->id))
            ->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'Cashier')->first());

        $custom = Role::create(['name' => 'Runner', 'guard_name' => 'web']);
        User::factory()->create(['role_id' => $custom->id]);
        $this->actingAs($admin)->delete($this->url("/cp/roles/{$custom->id}"))->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'Runner')->first());
    }

    public function test_staff_without_roles_permission_cannot_open_roles_screen(): void
    {
        $this->actingAs($this->staff('Manager'))->get($this->url('/cp/roles'))->assertForbidden();
    }

    /** A manager trusted with staff accounts must not be able to create an owner. */
    public function test_non_admin_with_users_permission_cannot_hand_out_the_admin_role(): void
    {
        Role::findByName('Manager')->givePermissionTo('users.manage');
        $manager = $this->staff('Manager');

        $this->actingAs($manager)->post($this->url('/cp/users'), [
            'name' => 'New Owner', 'email' => 'owner2@example.com', 'password' => 'password123',
            'role_id' => Role::findByName('Admin')->id,
        ])->assertForbidden();

        $this->actingAs($manager)->post($this->url('/cp/users'), [
            'name' => 'New Cashier', 'email' => 'cashier2@example.com', 'password' => 'password123',
            'role_id' => Role::findByName('Cashier')->id,
        ])->assertRedirect();

        $this->assertNull(User::where('email', 'owner2@example.com')->first());
        $this->assertTrue(User::where('email', 'cashier2@example.com')->first()->hasRole('Cashier'));
    }

    // ---------------------------------------------------------------- tenant isolation

    public function test_permission_changes_in_one_cafe_do_not_affect_another(): void
    {
        $cafeB = $this->createTenant('cafeb');

        // cafe A: cashier loses orders.view (and permissions get cached under cafe A's key)
        Role::findByName('Cashier')->revokePermissionTo('orders.view');
        $this->assertFalse($this->staff('Cashier')->can('orders.view'));

        // cafe B: untouched defaults
        $this->actingAsTenant($cafeB);
        RolePermissionSync::run();
        $cashierB = $this->staff('Cashier');
        $this->assertTrue($cashierB->can('orders.view'));

        // back in cafe A, still revoked
        $this->actingAsTenant($this->cafe);
        $this->assertFalse(User::where('email', '!=', $cashierB->email)->first()->can('orders.view'));
    }
}
