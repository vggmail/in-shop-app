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

    private function signupPath(int $days = 1): string
    {
        return '/store-signup/'.app(\App\Tenancy\SignupLink::class)->token(now()->addDays($days)->timestamp);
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
        $this->get($this->tenantUrl($this->cafe, $this->staffPath('cafea')))->assertOk();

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
        $this->get($this->tenantUrl($this->cafe, $this->signupPath()))->assertNotFound();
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
        $this->get(self::CENTRAL.$this->signupPath())->assertOk();

        $this->get(self::CENTRAL.'/')->assertNotFound();

        $this->get(self::CENTRAL.$this->staffPath('cafea'))->assertNotFound();
        $this->get(self::CENTRAL.'/cp/dashboard')->assertNotFound();
        $this->get(self::CENTRAL.'/customer/orders')->assertNotFound();
        $this->get(self::CENTRAL.'/view-logs')->assertNotFound();
    }

    public function test_signup_needs_a_valid_link(): void
    {
        foreach (['/signup', '/store-signup', '/store-signup/abc', '/store-signup/-', $this->signupPath().'0'] as $path) {
            $this->get(self::CENTRAL.$path)->assertNotFound();
        }
        // A later end time with the old signature
        $later = base_convert((string) now()->addYear()->timestamp, 10, 36);
        $this->get(self::CENTRAL.'/store-signup/'.$later.strstr($this->signupPath(), '-', false))->assertNotFound();

        $this->get(self::CENTRAL.$this->signupPath(-1))->assertForbidden()->assertSee('expired');

        foreach (['send-otp', 'verify-otp', 'register'] as $step) {
            $this->postJson(self::CENTRAL.'/auth/signup/'.$step, ['email' => 'a@x.test'])->assertForbidden();
        }

        // After the page the steps work, until the link ends
        $this->get(self::CENTRAL.$this->signupPath())->assertOk();
        $this->postJson(self::CENTRAL.'/auth/signup/register')->assertStatus(422);
        $this->travel(2)->days();
        $this->postJson(self::CENTRAL.'/auth/signup/register')->assertForbidden();
    }

    public function test_the_tenant_pages_show_the_real_domain(): void
    {
        config([
            'tenancy.base_domain' => 'shops.test', 'tenancy.central_host' => 'posapp.shops.test', 'tenancy.admin_host' => 'admin.shops.test',
        ]);
        $superAdmin = $this->centralUser('Super Admin');
        $base = 'https://admin.shops.test/cp/super-admin/tenants';

        $this->actingAs($superAdmin)->get($base)->assertOk()->assertSee('href="https://cafea.shops.test"', false);
        foreach (['/create', '/'.$this->cafe->id.'/edit'] as $page) {
            $this->actingAs($superAdmin)->get($base.$page)->assertOk()->assertSee('>.shops.test<', false)->assertDontSee('>.localhost<', false);
        }
    }

    public function test_the_super_admin_finds_a_working_signup_link(): void
    {
        $page = $this->actingAs($this->centralUser('Super Admin'))->get(self::ADMIN.'/cp/super-admin/tenants')->assertOk();

        $this->assertSame(1, preg_match('#http://posapp\.localhost/store-signup/[a-z0-9-]+#', $page->getContent(), $link));
        $this->get($link[0])->assertOk()->assertSee('signupForm');
    }

    // ---- Admin host --------------------------------------------------------

    public function test_admin_host_serves_login_and_tenant_management(): void
    {
        $this->get(self::ADMIN.$this->staffPath('@admin'))->assertOk();
        $this->get(self::ADMIN.'/')->assertNotFound();

        $superAdmin = $this->centralUser('Super Admin');
        $this->actingAs($superAdmin)->get(self::ADMIN.'/')->assertRedirect('/cp/dashboard');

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
        $this->get(self::ADMIN.$this->signupPath())->assertNotFound();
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

    public function test_the_subdomain_of_a_cafe_never_changes(): void
    {
        $superAdmin = $this->centralUser('Super Admin');

        $this->actingAs($superAdmin)
            ->put(self::ADMIN.'/cp/super-admin/tenants/'.$this->cafe->id, [
                'name' => 'Renamed Cafe',
                'subdomain' => 'another',
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        // Printed QR codes and the database belong to the subdomain
        $this->assertSame(['Renamed Cafe', 'cafea'], [$this->cafe->fresh()->name, $this->cafe->fresh()->subdomain]);
    }

    // ---- Demo cafe on the signup host --------------------------------------

    private function demoOnCentral(): void
    {
        config(['tenancy.central_host' => 'cafea.localhost', 'tenancy.demo_on_central' => true]);
    }

    public function test_the_signup_host_can_also_be_the_demo_cafe(): void
    {
        $this->demoOnCentral();
        $this->cafe->update(['disable_home_page' => true]);
        $user = $this->cafeUser('Admin');

        $this->get('http://cafea.localhost'.$this->signupPath())->assertOk()->assertSee('signupForm');
        $this->get('http://cafea.localhost/')->assertRedirect('/cp/dashboard');
        $this->get('http://cafea.localhost/cp/dashboard')->assertRedirect(route('login'));
        $this->get('http://cafea.localhost'.$this->staffPath('cafea'))->assertOk();
        $this->post('http://cafea.localhost'.$this->staffPath('cafea'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/cp/dashboard');
        $this->get('http://cafea.localhost/cp/dashboard')->assertOk();
        $this->get('http://cafea.localhost/cp/super-admin/tenants')->assertNotFound();

        $this->get(self::ADMIN.$this->signupPath())->assertNotFound();
    }

    public function test_signup_on_the_demo_host_works_on_the_central_database(): void
    {
        $this->demoOnCentral();
        \Illuminate\Support\Facades\Mail::fake();

        $this->get('http://cafea.localhost'.$this->signupPath())->assertOk();
        $this->postJson('http://cafea.localhost/auth/signup/send-otp', ['email' => 'new@owner.test'])->assertOk();

        $this->assertSame(1, \App\Models\EmailLog::on('mysql')->where('recipient', 'new@owner.test')->count());
        $this->actingAsTenant($this->cafe);
        $this->assertSame(0, \App\Models\EmailLog::where('recipient', 'new@owner.test')->count(), 'demo users must not see who signs up');
    }

    public function test_without_an_open_demo_cafe_the_host_is_only_the_signup(): void
    {
        $this->demoOnCentral();

        foreach ([['is_active' => false], ['is_active' => true, 'expires_at' => now()->subDay()]] as $closed) {
            $this->cafe->update($closed);
            $this->get('http://cafea.localhost/')->assertNotFound();
            $this->get('http://cafea.localhost'.$this->signupPath())->assertOk();
            $this->get('http://cafea.localhost'.$this->staffPath('cafea'))->assertNotFound();
        }
    }

    public function test_only_the_super_admin_can_use_the_demo_name(): void
    {
        config(['tenancy.central_host' => 'retailapp.localhost']);
        $superAdmin = $this->centralUser('Super Admin');
        $create = fn () => $this->actingAs($superAdmin)
            ->from(self::ADMIN.'/cp/super-admin/tenants/create')
            ->post(self::ADMIN.'/cp/super-admin/tenants', ['name' => 'Demo', 'subdomain' => 'retailapp']); // no e-mail: creates nothing

        $create()->assertSessionHasErrors(['subdomain', 'email']);

        config(['tenancy.demo_on_central' => true]);
        $create()->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('subdomain');
        $this->assertTrue(app(\App\Tenancy\HostResolver::class)->isReserved('retailapp'), 'the public signup may not take it');
    }

    public function test_a_cafe_login_is_worth_nothing_on_another_host(): void
    {
        $superAdmin = $this->centralUser('Super Admin');
        $user = $this->cafeUser('Admin');
        // Same id in both databases, as with the first user of every cafe
        User::where('id', $user->id)->update(['id' => $superAdmin->id]);

        $this->post($this->tenantUrl($this->cafe, $this->staffPath('cafea')), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/cp/dashboard');
        $session = session()->getId();

        // The visitor copies the cookie of the cafe to the Super Admin host
        $this->app['auth']->forgetGuards();
        $this->withCookie(config('session.cookie'), $session)
            ->get(self::ADMIN.'/cp/super-admin/tenants')
            ->assertNotFound();
    }

    // ---- Custom domain -----------------------------------------------------

    public function test_a_custom_domain_opens_the_cafe_and_stays_in_the_address(): void
    {
        $this->createTenant('cafeb');
        $this->cafe->update(['custom_domain' => 'mycafe.test']);
        $user = $this->cafeUser('Admin');

        $this->get('https://mycafe.test/')->assertOk()->assertSee('Cafea Cafe')->assertDontSee('cafea.localhost');
        $this->get('https://www.mycafe.test'.$this->staffPath('cafea'))->assertOk();
        $this->get($this->tenantUrl($this->cafe, $this->staffPath('cafea')))->assertOk();

        $this->get('https://mycafe.test/cp/dashboard')->assertNotFound();
        $this->post('https://mycafe.test'.$this->staffPath('cafea'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('https://mycafe.test/cp/dashboard');
        $this->get('https://mycafe.test/cp/dashboard')->assertOk();

        $this->get('https://mycafe.test'.$this->signupPath())->assertNotFound();
        $this->get('https://mycafe.test/cp/super-admin/tenants')->assertNotFound();
        $this->get('https://other.test/')->assertNotFound();
        $this->get('https://shop.mycafe.test/')->assertNotFound();

        $this->cafe->update(['is_active' => false]);
        $this->get('https://mycafe.test/')->assertNotFound();
    }

    public function test_the_super_admin_sets_the_custom_domain(): void
    {
        $superAdmin = $this->centralUser('Super Admin');
        $other = $this->createTenant('cafeb', ['custom_domain' => 'taken.test']);
        $save = fn (?string $domain) => $this->actingAs($superAdmin)->put(self::ADMIN.'/cp/super-admin/tenants/'.$this->cafe->id, [
            'name' => 'Cafea Cafe', 'subdomain' => 'cafea', 'is_active' => 1, 'custom_domain' => $domain,
        ]);

        $save(' https://www.MyCafe.com/menu ')->assertSessionHasNoErrors();
        $this->assertSame('mycafe.com', $this->cafe->fresh()->custom_domain);
        $this->actingAs($superAdmin)->get(self::ADMIN.'/cp/super-admin/tenants')->assertSee('https://mycafe.com');
        $this->actingAs($superAdmin)->get(self::ADMIN.'/cp/super-admin/tenants/'.$this->cafe->id.'/edit')->assertSee('value="mycafe.com"', false);

        foreach (['taken.test', 'posapp.localhost', 'cafeb.localhost', 'localhost', 'my cafe.com', '127.0.0.1', 'mycafe'] as $wrong) {
            $save($wrong)->assertSessionHasErrors('custom_domain');
        }
        $this->assertSame('mycafe.com', $this->cafe->fresh()->custom_domain);

        $save('')->assertSessionHasNoErrors();
        $this->assertNull($this->cafe->fresh()->custom_domain);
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
        $this->get('http://127.0.0.1'.$this->staffPath('cafea'))->assertOk();
    }
}
