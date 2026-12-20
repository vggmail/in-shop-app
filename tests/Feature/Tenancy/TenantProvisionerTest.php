<?php

namespace Tests\Feature\Tenancy;

use App\Authorization\Permissions;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Provisioning\DatabaseProvisioner;
use App\Tenancy\Provisioning\ProvisioningException;
use App\Tenancy\TenantProvisioner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Creating a cafe end to end (uses the prepared test database inshop_test_cafeb).
 */
class TenantProvisionerTest extends TestCase
{
    use InteractsWithTenancy;

    private function provision(): \App\Tenancy\ProvisionedTenant
    {
        return app(TenantProvisioner::class)->provision(
            ['name' => 'Cafe B', 'subdomain' => 'CafeB'],
            ['name' => 'Owner B', 'email' => 'owner@cafeb.test', 'password' => 'secret-pass-1']
        );
    }

    public function test_creates_record_database_roles_and_owner(): void
    {
        $result = $this->provision();

        $this->assertSame('cafeb', $result->tenant->subdomain);
        $this->assertSame('inshop_test_cafeb', $result->database);
        $this->assertTrue(Tenant::on('mysql')->where('subdomain', 'cafeb')->exists());

        $this->actingAsTenant($result->tenant);
        $owner = User::where('email', 'owner@cafeb.test')->firstOrFail();
        $this->assertTrue(Hash::check('secret-pass-1', $owner->password));
        $this->assertSame('Admin', $owner->role->name);
        $this->assertTrue($owner->hasRole('Admin'));

        // Default roles and the full permission catalogue exist in the new cafe
        foreach (['Manager', 'Cashier', 'Kitchen'] as $role) {
            $this->assertTrue(Role::where('name', $role)->exists(), $role);
        }
        $this->assertSame(count(Permissions::all()), DB::table('permissions')->count());

        $this->assertSame(30, \App\Models\RestaurantTable::active()->count()); // default floor plans

        // ...and nothing leaked into the central database
        $this->assertFalse(User::on('mysql')->where('email', 'owner@cafeb.test')->exists());
    }

    public function test_the_previous_database_context_is_restored(): void
    {
        $cafeA = $this->createTenant('cafea');
        $this->actingAsTenant($cafeA);
        $cacheKey = config('permission.cache.key');

        $this->provision();

        $this->assertSame('tenant', DB::getDefaultConnection());
        $this->assertSame('inshop_test_cafea', DB::connection('tenant')->getDatabaseName());
        $this->assertSame($cacheKey, config('permission.cache.key'));
        $this->assertSame($cafeA->id, app('tenant')->id);
    }

    public function test_a_failed_database_removes_the_tenant_record_again(): void
    {
        $this->app->instance(DatabaseProvisioner::class, new class implements DatabaseProvisioner {
            public function create(string $database): void
            {
                throw new ProvisioningException('cPanel could not create database: limit reached');
            }

            public function check(): string
            {
                return 'fake';
            }
        });

        try {
            $this->provision();
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('limit reached', $e->getMessage());
        }

        $this->assertSame(0, Tenant::on('mysql')->withTrashed()->count(), 'the name is free for a retry');
        $this->assertSame('mysql', DB::getDefaultConnection());
    }

    public function test_an_existing_cafe_database_is_never_handed_to_a_new_owner(): void
    {
        // Left over from an earlier cafe whose record is gone: it still has an account
        DB::table('inshop_test_cafeb.users')->insert([
            'name' => 'Old owner', 'email' => 'old@cafeb.test', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $this->provision();
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('already belongs to a cafe', $e->getMessage());
        }

        $this->assertSame(0, Tenant::on('mysql')->withTrashed()->count());
        $this->assertSame(1, DB::table('inshop_test_cafeb.users')->count(), 'old data untouched');
    }

    public function test_only_one_cafe_is_set_up_at_a_time(): void
    {
        $held = Cache::lock('tenancy:provisioning', 600);
        $this->assertTrue($held->get(), 'another signup is running');

        // Waiting for the lock takes a real minute: let the clock jump instead
        Sleep::fake(syncWithCarbon: true);

        try {
            $this->provision();
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('Another cafe is being set up', $e->getMessage());
        } finally {
            $held->release();
        }

        $this->assertSame(0, Tenant::on('mysql')->withTrashed()->count());
    }

    public function test_public_signup_creates_a_cafe_and_returns_an_auto_login_link(): void
    {
        config([
            'tenancy.base_domain' => 'localhost',
            'tenancy.central_host' => 'posapp.localhost',
            'tenancy.admin_host' => 'admin.localhost',
        ]);
        Mail::fake();

        $response = $this->withSession(['signup_link_until' => now()->addDay()->timestamp, 'signup_email_verified_owner@cafeb.test' => true])
            ->postJson('http://posapp.localhost/auth/signup/register', [
                'business_name' => 'CafeB',
                'business_type' => 'cafe',
                'owner_name' => 'Owner B',
                'email' => 'owner@cafeb.test',
                'phone' => '9876543210',
                'whatsapp_number' => '9876543210',
                'password' => 'chai & samosa 42',
                'password_confirmation' => 'chai & samosa 42',
            ]);

        $response->assertOk()->assertJson(['status' => true]);
        $this->assertStringStartsWith('http://cafeb.localhost/autologin/', $response->json('redirect_url'));
        $this->assertTrue(Tenant::on('mysql')->where('subdomain', 'cafeb')->exists());

        // The owner logs in with the password they chose; it is not in the mail
        $hash = DB::table('inshop_test_cafeb.users')->where('email', 'owner@cafeb.test')->value('password');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('chai & samosa 42', $hash));
        Mail::assertSent(\App\Mail\TenantWelcomeMail::class, function ($mail) {
            $html = $mail->render();

            return ! str_contains($html, 'samosa') && ! str_contains($html, 'password123') && str_contains($html, '/login/');
        });
    }

    public function test_a_signup_without_a_good_password_creates_nothing(): void
    {
        config(['tenancy.base_domain' => 'localhost', 'tenancy.central_host' => 'posapp.localhost', 'tenancy.admin_host' => 'admin.localhost']);
        $form = ['business_name' => 'CafeB', 'business_type' => 'cafe', 'owner_name' => 'Owner B', 'email' => 'owner@cafeb.test', 'phone' => '9876543210', 'whatsapp_number' => '9876543210'];

        foreach ([[], ['password' => 'short', 'password_confirmation' => 'short'], ['password' => 'long-enough-1', 'password_confirmation' => 'something-else']] as $password) {
            $this->travel(2)->minutes(); // only two signups a minute
            $this->withSession(['signup_link_until' => now()->addDay()->timestamp, 'signup_email_verified_owner@cafeb.test' => true])
                ->postJson('http://posapp.localhost/auth/signup/register', $form + $password)
                ->assertStatus(422)->assertJsonValidationErrors('password');
        }
        $this->assertSame(0, Tenant::on('mysql')->withTrashed()->count());
    }

    public function test_signup_never_hands_out_a_reserved_name(): void
    {
        config([
            'tenancy.base_domain' => 'localhost',
            'tenancy.central_host' => 'posapp.localhost',
            'tenancy.admin_host' => 'admin.localhost',
        ]);
        // Record which database would be created, without creating one
        $fake = new class implements DatabaseProvisioner {
            public array $requested = [];

            public function create(string $database): void
            {
                $this->requested[] = $database;
                throw new ProvisioningException('stop here');
            }

            public function check(): string
            {
                return 'fake';
            }
        };
        $this->app->instance(DatabaseProvisioner::class, $fake);

        $this->withSession(['signup_link_until' => now()->addDay()->timestamp, 'signup_email_verified_owner@x.test' => true])
            ->postJson('http://posapp.localhost/auth/signup/register', [
                'business_name' => 'Admin', 'business_type' => 'cafe', 'owner_name' => 'O',
                'email' => 'owner@x.test', 'phone' => '9876543210', 'whatsapp_number' => '9876543210',
                'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
            ]);

        $this->assertSame(['inshop_test_admin1'], $fake->requested);

        $this->assertFalse(Tenant::on('mysql')->withTrashed()->where('subdomain', 'admin')->exists());
    }
}
