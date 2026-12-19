<?php

namespace Tests\Feature\Tenancy;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * posapp.* = signup, admin.* = Super Admin, {cafe}.* = cafes (config/tenancy.php).
 * Tested on *.localhost, the same shape as *.ovinfinity.com.
 */
class DomainSeparationTest extends TestCase
{
    use InteractsWithTenancy;

    private const CENTRAL = 'http://posapp.localhost';
    private const ADMIN = 'http://admin.localhost';

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.base_domain' => 'localhost',
            'tenancy.central_host' => 'posapp.localhost',
            'tenancy.admin_host' => 'admin.localhost',
            'tenancy.local_fallback' => false,
        ]);

        $this->cafe = $this->createTenant('cafea');
    }

    /** A user in the central database: the one the admin host logs in against. */
    private function centralUser(string $role): User
    {
        $roleModel = Role::on('mysql')->firstOrCreate(['name' => $role]);

        return User::on('mysql')->create([
            'name' => $role.' User',
            'email' => strtolower(str_replace(' ', '', $role)).'@platform.test',
            'password' => bcrypt('password'),
            'role_id' => $roleModel->id,
        ]);
    }

    /** A user in the cafe's own database. */
    private function cafeUser(string $role): User
    {
        $this->actingAsTenant($this->cafe);
        $roleModel = Role::firstOrCreate(['name' => $role]);

        return User::factory()->create(['role_id' => $roleModel->id]);
    }

    // ---- Cafe host -------------------------------------------------------

    public function test_cafe_host_serves_storefront_login_and_panel(): void
    {
        $this->get($this->tenantUrl($this->cafe))->assertOk();
        $this->get($this->tenantUrl($this->cafe, '/login'))->assertOk();

        $this->actingAs($this->cafeUser('Admin'))
            ->get($this->tenantUrl($this->cafe, '/cp/dashboard'))
            ->assertOk();
    }

    public function test_super_admin_pages_do_not_exist_on_a_cafe_host(): void
    {
        $superAdmin = $this->cafeUser('Super Admin');

        $this->actingAs($superAdmin)->get($this->tenantUrl($this->cafe, '/cp/super-admin/tenants'))->assertNotFound();
        $this->actingAs($superAdmin)->get($this->tenantUrl($this->cafe, '/view-logs'))->assertNotFound();
        $this->get($this->tenantUrl($this->cafe, '/run-migrate'))->assertNotFound();
    }

    public function test_signup_does_not_exist_on_a_cafe_host(): void
    {
        $this->get($this->tenantUrl($this->cafe, '/signup'))->assertNotFound();
        $this->post($this->tenantUrl($this->cafe, '/auth/signup/send-otp'))->assertNotFound();
    }

    public function test_unknown_and_inactive_cafes_are_not_found(): void
    {
        $this->get('http://nosuchcafe.localhost/')->assertNotFound();

        $this->createTenant('cafeb', ['is_active' => false]);
        $this->get('http://cafeb.localhost/')->assertNotFound();
    }

    // ---- Central host (posapp) ------------------------------------------

    public function test_central_host_serves_signup_only(): void
    {
        $this->get(self::CENTRAL.'/')->assertRedirect(route('central.signup'));
        $this->get(self::CENTRAL.'/signup')->assertOk();

        $this->get(self::CENTRAL.'/login')->assertNotFound();
        $this->get(self::CENTRAL.'/cp/dashboard')->assertNotFound();
        $this->get(self::CENTRAL.'/customer/orders')->assertNotFound();
        $this->get(self::CENTRAL.'/view-logs')->assertNotFound();
    }

    // ---- Admin host --------------------------------------------------------

    public function test_admin_host_serves_login_and_tenant_management(): void
    {
        $this->get(self::ADMIN.'/login')->assertOk();
        $this->get(self::ADMIN.'/')->assertRedirect('/cp/dashboard');

        $superAdmin = $this->centralUser('Super Admin');

        $this->actingAs($superAdmin)->get(self::ADMIN.'/cp/dashboard')
            ->assertRedirect(route('super-admin.tenants.index'));

        $this->actingAs($superAdmin)->get(self::ADMIN.'/cp/super-admin/tenants')
            ->assertOk()
            ->assertSee('Cafea Cafe')       // the tenant list comes from the central database
            ->assertDontSee('POS Screen');  // no cafe links on the admin host

        $this->actingAs($superAdmin)->get(self::ADMIN.'/view-logs')->assertOk();
    }

    public function test_admin_host_has_no_cafe_pages_or_storefront(): void
    {
        $superAdmin = $this->centralUser('Super Admin');

        foreach (['/cp/pos', '/cp/orders', '/cp/items', '/cp/settings', '/cp/users'] as $path) {
            $this->actingAs($superAdmin)->get(self::ADMIN.$path)->assertNotFound();
        }
        $this->get(self::ADMIN.'/signup')->assertNotFound();
        $this->get(self::ADMIN.'/customer/orders')->assertNotFound();
    }

    public function test_admin_host_is_for_super_admins_only(): void
    {
        $this->actingAs($this->centralUser('Admin'))
            ->get(self::ADMIN.'/cp/super-admin/tenants')
            ->assertForbidden();
    }

    public function test_super_admin_cannot_create_a_cafe_on_a_reserved_subdomain(): void
    {
        $superAdmin = $this->centralUser('Super Admin');

        foreach (['posapp', 'admin', 'www', 'mail'] as $subdomain) {
            $this->actingAs($superAdmin)
                ->from(self::ADMIN.'/cp/super-admin/tenants/create')
                ->post(self::ADMIN.'/cp/super-admin/tenants', [
                    'name' => 'Reserved',
                    'subdomain' => $subdomain,
                    'email' => 'owner@cafe.test',
                    'password' => 'password123',
                    'password_confirmation' => 'password123',
                ])
                ->assertSessionHasErrors('subdomain');
        }

        $this->assertSame(1, Tenant::on('mysql')->count(), 'no tenant was created');
    }

    public function test_an_existing_tenant_can_keep_its_subdomain_on_update(): void
    {
        $superAdmin = $this->centralUser('Super Admin');

        $this->actingAs($superAdmin)
            ->put(self::ADMIN.'/cp/super-admin/tenants/'.$this->cafe->id, [
                'name' => 'Renamed Cafe',
                'subdomain' => 'cafea',
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed Cafe', $this->cafe->fresh()->name);
    }

    // ---- Other hosts -------------------------------------------------------

    public function test_reserved_and_unknown_hosts_are_not_found(): void
    {
        $this->get('http://www.localhost/')->assertNotFound();
        $this->get('http://mail.localhost/login')->assertNotFound();
        $this->get('http://127.0.0.1/')->assertNotFound();
    }

    public function test_local_fallback_keeps_127_0_0_1_working(): void
    {
        config(['tenancy.local_fallback' => true]);

        $this->get('http://127.0.0.1/')->assertOk();
        $this->get('http://127.0.0.1/login')->assertOk();
    }
}
