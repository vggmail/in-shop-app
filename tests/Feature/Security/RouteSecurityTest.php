<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class RouteSecurityTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::firstOrCreate(['name' => $role]);

        return User::factory()->create(['role_id' => $roleModel->id]);
    }

    /**
     * Maintenance/debug URLs (run migrations, read server logs, print mail
     * config) used to be public. They are now Super Admin only.
     */
    private array $utilityUrls = ['/fix-storage', '/run-migrate', '/optimize', '/clear-cache', '/view-logs', '/test-email'];

    public function test_utility_urls_are_closed_to_guests(): void
    {
        foreach ($this->utilityUrls as $path) {
            $this->get($this->tenantUrl($this->cafe, $path))->assertRedirect();
        }

        $this->getJson($this->tenantUrl($this->cafe, '/api/clear-cache'))->assertUnauthorized();
    }

    public function test_utility_urls_are_closed_to_store_staff_and_admins(): void
    {
        foreach (['Cashier', 'Admin'] as $role) {
            $user = $this->userWithRole($role);
            foreach ($this->utilityUrls as $path) {
                $this->actingAs($user)->get($this->tenantUrl($this->cafe, $path))->assertForbidden();
            }
        }
    }

    public function test_super_admin_can_still_use_a_utility_url(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'))
            ->get($this->tenantUrl($this->cafe, '/view-logs'))
            ->assertOk();
    }

    /** Anyone could create a staff account on any cafe and get into /cp. */
    public function test_public_staff_registration_is_disabled_by_default(): void
    {
        $this->get($this->tenantUrl($this->cafe, '/register'))->assertNotFound();

        $this->post($this->tenantUrl($this->cafe, '/register'), [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertNull(User::where('email', 'intruder@example.com')->first());
    }

    public function test_guest_is_redirected_to_login_from_control_panel(): void
    {
        $this->get($this->tenantUrl($this->cafe, '/cp/dashboard'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_bare_cp_url_redirects_to_dashboard(): void
    {
        $this->actingAs($this->userWithRole('Admin'))
            ->get($this->tenantUrl($this->cafe, '/cp'))
            ->assertRedirect('/cp/dashboard');
    }

    public function test_cashier_cannot_open_admin_only_pages(): void
    {
        $cashier = $this->userWithRole('Cashier');

        foreach (['/cp/users', '/cp/settings', '/cp/settings/payments', '/cp/logs', '/cp/super-admin/tenants'] as $path) {
            $this->actingAs($cashier)
                ->get($this->tenantUrl($this->cafe, $path))
                ->assertForbidden();
        }
    }

    /** Cashier used to be able to create an Admin account for themselves. */
    public function test_cashier_cannot_create_users(): void
    {
        $cashier = $this->userWithRole('Cashier');
        $adminRole = Role::firstOrCreate(['name' => 'Admin']);

        $this->actingAs($cashier)
            ->post($this->tenantUrl($this->cafe, '/cp/users'), [
                'name' => 'Sneaky Admin',
                'email' => 'sneaky@example.com',
                'password' => 'password123',
                'role_id' => $adminRole->id,
            ])
            ->assertForbidden();

        $this->assertNull(User::where('email', 'sneaky@example.com')->first());
    }

    /** Settings used role_id IN (1,2); in tenant DBs id 2 is Cashier. */
    public function test_cashier_cannot_change_store_settings_even_with_role_id_2(): void
    {
        // The layout of a real cafe database: Admin = 1, Cashier = 2
        Role::forceCreate(['id' => 1, 'name' => 'Admin']);
        Role::forceCreate(['id' => 2, 'name' => 'Cashier']);
        $cashier = User::factory()->create(['role_id' => 2]);
        $this->assertSame(2, $cashier->role_id);

        $this->actingAs($cashier)
            ->post($this->tenantUrl($this->cafe, '/cp/settings'), ['name' => 'Hacked Cafe'])
            ->assertForbidden();
    }

    public function test_admin_can_open_store_settings_but_not_super_admin(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->get($this->tenantUrl($this->cafe, '/cp/settings'))->assertOk();
        $this->actingAs($admin)->get($this->tenantUrl($this->cafe, '/cp/super-admin/tenants'))->assertForbidden();
    }

    public function test_forbidden_page_explains_why_and_links_back_to_dashboard(): void
    {
        $this->actingAs($this->userWithRole('Admin'))
            ->get($this->tenantUrl($this->cafe, '/cp/super-admin/tenants'))
            ->assertForbidden()
            ->assertSee('Only platform super admins can access this page.')
            ->assertSee('Back to Dashboard');
    }

    public function test_super_admin_can_open_tenant_management(): void
    {
        $superAdmin = $this->userWithRole('Super Admin');

        $this->actingAs($superAdmin)
            ->get($this->tenantUrl($this->cafe, '/cp/super-admin/tenants'))
            ->assertOk();
    }

    public function test_super_admin_switches_the_menus_of_a_cafe(): void
    {
        $superAdmin = $this->userWithRole('Super Admin');
        $path = $this->tenantUrl($this->cafe, '/cp/super-admin/tenants/'.$this->cafe->id);
        $form = ['name' => $this->cafe->name, 'subdomain' => $this->cafe->subdomain, 'is_active' => 1, 'menus_shown' => 1];
        $all = array_keys(\App\Models\Tenant::MENUS);

        $this->actingAs($superAdmin)->get($path.'/edit')->assertOk()->assertSee('value="payroll"', false)->assertSee('value="attendance"', false);

        $this->actingAs($superAdmin)->put($path, $form + ['enabled_menus' => array_diff($all, ['payroll'])])->assertSessionHasNoErrors();
        $this->assertFalse($this->cafe->fresh()->isMenuEnabled('payroll'));
        $this->assertTrue($this->cafe->fresh()->isMenuEnabled('attendance'));

        $this->actingAs($superAdmin)->put($path, $form)->assertSessionHasNoErrors(); // everything unticked
        $this->assertFalse($this->cafe->fresh()->isMenuEnabled('pos'));

        $this->actingAs($superAdmin)->put($path, $form + ['enabled_menus' => $all])->assertSessionHasNoErrors();
        $this->assertNull($this->cafe->fresh()->enabled_menus);
    }

    /** payments/{id} was registered first and swallowed "export". */
    public function test_payments_export_route_is_reachable(): void
    {
        $route = Route::getRoutes()->match(Request::create($this->tenantUrl($this->cafe, '/cp/payments/export')));

        $this->assertSame('payments.export', $route->getName());
    }
}
