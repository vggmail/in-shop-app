<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Multi-tenant test support.
 *
 * Test databases (created once on the dev machine / CI):
 *   inshop_test_central  - central DB (tenants registry)
 *   inshop_test_cafea    - tenant "cafea"
 *   inshop_test_cafeb    - tenant "cafeb"
 *
 * The first test using this trait runs migrate:fresh on all of them; every
 * test then starts from empty tables. Transactions are not used because a
 * request switches the tenant connection (purge + reconnect), which would
 * silently drop an open transaction.
 */
trait InteractsWithTenancy
{
    /** Tenant subdomains that have a test database. */
    protected array $testTenantSubdomains = ['cafea', 'cafeb'];

    protected function setUpInteractsWithTenancy(): void
    {
        if (! TenancyTestState::$migrated) {
            $this->migrateTestDatabases();
            TenancyTestState::$migrated = true;
        }

        // Always start empty, also right after migrating: data migrations (e.g.
        // default roles) would otherwise leave rows that make the first test
        // behave differently from the rest.
        $this->emptyTestDatabases();

        DB::setDefaultConnection('mysql');
        app()->forgetInstance('tenant');
    }

    /**
     * Leave the test databases empty, so tests that don't use this trait
     * (e.g. RefreshDatabase ones on localhost) never pick up a leftover tenant.
     */
    protected function tearDownInteractsWithTenancy(): void
    {
        $this->emptyTestDatabases();
    }

    /**
     * Register a tenant in the central database. Its database must be one of
     * the prepared test databases.
     */
    protected function createTenant(string $subdomain = 'cafea', array $attributes = []): Tenant
    {
        if (! in_array($subdomain, $this->testTenantSubdomains, true)) {
            throw new InvalidArgumentException("No test database for tenant '{$subdomain}'.");
        }

        return Tenant::on('mysql')->create(array_merge([
            'subdomain' => $subdomain,
            'name' => ucfirst($subdomain).' Cafe',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * Switch the application into the tenant's context, exactly as the
     * IdentifyTenant middleware does for a request.
     */
    protected function actingAsTenant(Tenant $tenant): static
    {
        app(TenantManager::class)->initialize($tenant);

        return $this;
    }

    /** Absolute URL on the tenant's subdomain, e.g. http://cafea.localhost/cp/dashboard */
    protected function tenantUrl(Tenant|string $tenant, string $path = '/'): string
    {
        $subdomain = $tenant instanceof Tenant ? $tenant->subdomain : $tenant;

        return 'http://'.$subdomain.'.localhost/'.ltrim($path, '/');
    }

    /**
     * Brings the test databases up to date. Only new migrations run, so a test
     * run does not drop and rebuild ~300 tables every time (heavy DDL is what
     * hurts most if MySQL stops in the middle). For a full rebuild, e.g. after
     * editing an old migration, run:  TEST_FRESH_DB=1 php artisan test
     */
    private function migrateTestDatabases(): void
    {
        $command = getenv('TEST_FRESH_DB') ? 'migrate:fresh' : 'migrate';

        Artisan::call($command, ['--database' => 'mysql', '--force' => true]);

        foreach ($this->testTenantSubdomains as $subdomain) {
            Config::set('database.connections.tenant.database', $this->testTenantDatabase($subdomain));
            DB::purge('tenant');
            Artisan::call($command, ['--database' => 'tenant', '--force' => true]);
        }

        DB::purge('tenant');
    }

    private function emptyTestDatabases(): void
    {
        $databases = array_merge(
            [config('database.connections.mysql.database')],
            array_map(fn ($s) => $this->testTenantDatabase($s), $this->testTenantSubdomains)
        );

        $connection = DB::connection('mysql');
        $connection->statement('SET FOREIGN_KEY_CHECKS=0');

        foreach ($databases as $database) {
            if (! isset(TenancyTestState::$tables[$database])) {
                TenancyTestState::$tables[$database] = collect($connection->select(
                    "SELECT table_name AS name FROM information_schema.tables
                     WHERE table_schema = ? AND table_type = 'BASE TABLE' AND table_name <> 'migrations'",
                    [$database]
                ))->pluck('name')->all();
            }

            $tables = TenancyTestState::$tables[$database];
            if ($tables === []) {
                continue;
            }

            // Only empty tables that hold rows (one round trip per database to find
            // them). DELETE, not TRUNCATE: TRUNCATE recreates the table file each
            // time, and a MySQL stop in the middle of that needs crash recovery.
            // IDs keep counting up between tests; tests must not rely on them.
            $probe = implode(' UNION ALL ', array_map(
                fn ($t) => "(SELECT '{$t}' AS name FROM `{$database}`.`{$t}` LIMIT 1)",
                $tables
            ));

            foreach ($connection->select($probe) as $row) {
                $connection->delete("DELETE FROM `{$database}`.`{$row->name}`");
            }
        }

        $connection->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function testTenantDatabase(string $subdomain): string
    {
        return config('database.tenant_prefix').$subdomain;
    }
}
