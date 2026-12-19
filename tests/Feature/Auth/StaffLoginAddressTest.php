<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\StaffLogin;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** The staff login has a hidden address: nothing a visitor can open or guess leads there. */
class StaffLoginAddressTest extends TestCase
{
    use InteractsWithTenancy;

    private const ADMIN = 'http://admin.localhost';

    private Tenant $cafe;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.base_domain' => 'localhost', 'tenancy.central_host' => 'posapp.localhost',
            'tenancy.admin_host' => 'admin.localhost', 'tenancy.local_fallback' => false,
        ]);

        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        $this->user = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Admin'])->id]);
    }

    private function cafeUrl(string $path): string
    {
        return $this->tenantUrl($this->cafe, $path);
    }

    private function login(): \Illuminate\Testing\TestResponse
    {
        return $this->post($this->cafeUrl($this->staffPath('cafea')), ['email' => $this->user->email, 'password' => 'password']);
    }

    public function test_guessed_addresses_do_not_exist(): void
    {
        $key = app(StaffLogin::class)->key('cafea');

        foreach (['/login', '/admin', '/staff', '/login/admin', '/login/'.strrev($key), '/forgot-password', '/reset-password/x', '/cp', '/cp/dashboard', '/confirm-password'] as $path) {
            $response = $this->get($this->cafeUrl($path))->assertNotFound();
            $this->assertStringNotContainsString($key, $response->getContent().$response->headers, $path);
        }
        $this->post($this->cafeUrl('/login'), ['email' => $this->user->email, 'password' => 'password'])->assertNotFound();
        $this->getJson($this->cafeUrl('/cp/dashboard'))->assertUnauthorized();
    }

    public function test_the_storefront_does_not_show_the_address(): void
    {
        $home = $this->get($this->cafeUrl('/'))->assertOk();

        $this->assertStringNotContainsString(app(StaffLogin::class)->key('cafea'), $home->getContent().$home->headers);
    }

    public function test_the_key_of_one_site_does_not_open_another(): void
    {
        $this->createTenant('cafeb');
        $login = app(StaffLogin::class);

        $this->assertCount(3, array_unique([$login->key('cafea'), $login->key('cafeb'), $login->key(StaffLogin::PANEL)]));
        $this->get($this->cafeUrl($this->staffPath('cafea')))->assertOk()->assertSee('Enter your email and password.')->assertSee('Cafea Cafe');
        $this->get($this->cafeUrl($this->staffPath('cafeb')))->assertNotFound();
        $this->get(self::ADMIN.$this->staffPath('cafea'))->assertNotFound();
        $this->get(self::ADMIN.$this->staffPath(StaffLogin::PANEL))->assertOk()->assertDontSee('Cafea Cafe');
    }

    public function test_a_device_that_was_logged_in_finds_the_login_again(): void
    {
        $this->login()->assertRedirect('/cp/dashboard');
        $device = $this->get($this->cafeUrl('/cp/dashboard'))->assertOk()->getCookie(StaffLogin::COOKIE);
        $this->assertTrue($device->isHttpOnly());

        $this->post($this->cafeUrl('/logout'))->assertRedirect($this->cafeUrl($this->staffPath('cafea')));

        $this->get($this->cafeUrl('/cp/orders'))->assertNotFound(); // another device
        $this->withCookie(StaffLogin::COOKIE, $device->getValue());
        $this->get($this->cafeUrl('/cp/orders'))->assertRedirect($this->cafeUrl($this->staffPath('cafea')));
        $this->get(self::ADMIN.'/')->assertNotFound();               // the cookie of a cafe says nothing about the panel
        $this->get(self::ADMIN.'/cp/dashboard')->assertNotFound();
    }

    public function test_a_cafe_without_a_storefront_opens_on_the_login(): void
    {
        $this->cafe->update(['disable_home_page' => true]);

        $this->get($this->cafeUrl('/'))->assertRedirect('/cp/dashboard');
        $this->get($this->cafeUrl('/cp/dashboard'))->assertRedirect($this->cafeUrl($this->staffPath('cafea')));
    }

    public function test_the_password_mail_leads_to_the_hidden_address(): void
    {
        Notification::fake();
        $this->post($this->cafeUrl($this->staffPath('cafea', '/forgot-password')), ['email' => $this->user->email])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->user, \Illuminate\Auth\Notifications\ResetPassword::class, function ($mail) {
            $url = $mail->toMail($this->user)->actionUrl;
            $this->assertStringStartsWith($this->cafeUrl($this->staffPath('cafea', '/reset-password/')), $url);
            $this->get($url)->assertOk()->assertSee($this->user->email);

            return true;
        });
    }

    public function test_the_super_admin_sees_every_address(): void
    {
        $superAdmin = User::on('mysql')->create([
            'name' => 'Boss', 'email' => 'boss@platform.test', 'password' => bcrypt('password'),
            'role_id' => Role::on('mysql')->firstOrCreate(['name' => 'Super Admin'])->id,
        ]);

        $this->actingAs($superAdmin)->get(self::ADMIN.'/cp/super-admin/tenants')->assertOk()
            ->assertSee($this->cafeUrl($this->staffPath('cafea')));

        $this->artisan('login:links')->assertSuccessful()
            ->expectsOutputToContain(self::ADMIN.$this->staffPath(StaffLogin::PANEL));
    }
}
