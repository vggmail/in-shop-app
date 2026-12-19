<?php

namespace Tests\Feature\Console;

use App\Models\Tenant;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class MigrateTenantsCommandTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_migrates_every_tenant_and_succeeds(): void
    {
        $this->createTenant('cafea');
        $this->createTenant('cafeb', ['is_active' => false]); // inactive tenants are kept up to date too

        $this->artisan('tenants:migrate', ['--skip-central' => true])
            ->expectsOutputToContain('OK: inshop_test_cafea')
            ->expectsOutputToContain('OK: inshop_test_cafeb')
            ->assertExitCode(0);
    }

    public function test_creates_the_tables_of_a_cafe_once(): void
    {
        $cafe = $this->createTenant('cafea', ['floor_plans' => [['name' => 'Hall', 'start' => 1, 'end' => 4]]]);
        $this->artisan('tenants:migrate', ['--skip-central' => true])->expectsOutputToContain('created 4 tables')->assertExitCode(0);
        $this->artisan('tenants:migrate', ['--skip-central' => true])->doesntExpectOutputToContain('created')->assertExitCode(0);

        $this->actingAsTenant($cafe);
        $this->assertSame(['1', '2', '3', '4'], \App\Models\RestaurantTable::ordered()->pluck('name')->all());
    }

    public function test_can_limit_to_selected_tenants(): void
    {
        $this->createTenant('cafea');
        $this->createTenant('cafeb');

        $this->artisan('tenants:migrate', ['--skip-central' => true, '--tenant' => ['cafeb']])
            ->expectsOutputToContain('OK: inshop_test_cafeb')
            ->doesntExpectOutputToContain('inshop_test_cafea')
            ->assertExitCode(0);
    }

    /** A deploy pipeline must see a failure, and other tenants must still be migrated. */
    public function test_one_failing_tenant_does_not_stop_others_and_exit_code_is_non_zero(): void
    {
        // Database name longer than MySQL's 64-char limit: cannot exist.
        Tenant::on('mysql')->create([
            'subdomain' => str_repeat('x', 60),
            'name' => 'Broken Cafe',
            'is_active' => true,
        ]);
        $this->createTenant('cafea');

        $this->artisan('tenants:migrate', ['--skip-central' => true])
            ->expectsOutputToContain('FAILED: inshop_test_'.str_repeat('x', 60))
            ->expectsOutputToContain('OK: inshop_test_cafea')
            ->assertExitCode(1);
    }

    public function test_mail_test_command_never_prints_the_smtp_password(): void
    {
        config([
            'mail.default' => 'array',
            'mail.mailers.array.password' => 'super-secret-password',
            'mail.mailers.smtp.password' => 'super-secret-password',
        ]);

        $this->artisan('mail:test', ['email' => 'owner@example.com'])
            ->doesntExpectOutputToContain('super-secret-password')
            ->expectsOutputToContain('Test email sent to owner@example.com')
            ->assertExitCode(0);
    }
}
