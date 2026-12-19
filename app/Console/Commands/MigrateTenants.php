<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Tables\FloorPlanTables;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Migrates the central database and then every tenant database.
 *
 * Replaces the old public /run-migrate URL. Safe for CI/deploy pipelines:
 * never prompts, keeps going when one tenant fails, and exits non-zero if
 * anything failed so the deploy can stop.
 */
class MigrateTenants extends Command
{
    protected $signature = 'tenants:migrate
        {--tenant=* : Only migrate these tenant subdomains}
        {--skip-central : Do not migrate the central database}
        {--seed : Seed the tenant databases after migrating}';

    protected $description = 'Run migrations for the central database and all tenant databases';

    /** Hosts that are not real tenants. */
    private const RESERVED = ['localhost', '127', 'www'];

    public function handle(TenantManager $tenants): int
    {
        $failed = [];

        if (! $this->option('skip-central')) {
            $this->info('Migrating central database (mysql)...');
            try {
                Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]);
                $this->line(Artisan::output());

                // The central database can be a cafe itself (local "localhost" tenant)
                $central = Tenant::on('mysql')->where('subdomain', 'localhost')->first();
                if ($central) {
                    $this->createTables($tenants, $central);
                }
            } catch (\Throwable $e) {
                $this->error('Central migration failed: '.$e->getMessage());

                // Tenant schemas may depend on central changes: stop here.
                return self::FAILURE;
            }
        }

        // Inactive tenants are migrated too, so re-activating one never
        // leaves it on an old schema. Soft-deleted tenants are skipped.
        $query = Tenant::on('mysql')->whereNotIn('subdomain', self::RESERVED);
        if ($only = $this->option('tenant')) {
            $query->whereIn('subdomain', $only);
        }
        $list = $query->orderBy('id')->get();

        if ($list->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        foreach ($list as $tenant) {
            $dbName = $tenants->databaseNameFor($tenant);
            $this->info("==> {$tenant->name} ({$dbName})");

            try {
                // Local/VPS: make sure the database exists. On cPanel the app user
                // usually cannot create databases; that is handled by provisioning.
                try {
                    DB::connection('mysql')->statement(
                        "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
                    );
                } catch (\Throwable $e) {
                    // Ignore: migrate below fails clearly if the DB really is missing.
                }

                Config::set('database.connections.tenant.database', $dbName);
                DB::purge('tenant');
                // Migrations may change roles/permissions: clear this tenant's cache key.
                $tenants->scopePermissionCache($dbName);

                $options = ['--database' => 'tenant', '--force' => true];
                if ($this->option('seed')) {
                    $options['--seed'] = true;
                }

                Artisan::call('migrate', $options);
                $this->line(Artisan::output());

                // Seed base data (roles etc.) if this database was never seeded.
                if (DB::connection('tenant')->table('tenants')->count() === 0) {
                    Artisan::call('db:seed', ['--database' => 'tenant', '--force' => true]);
                    $this->info('    seeded base data');
                }

                $this->createTables($tenants, $tenant);

                $this->info("    OK: {$dbName}");
            } catch (\Throwable $e) {
                $failed[] = $tenant->subdomain;
                $this->error("    FAILED: {$dbName}: ".$e->getMessage());
            }
        }

        DB::purge('tenant');

        if ($failed) {
            $this->error(count($failed).' tenant(s) failed: '.implode(', ', $failed));

            return self::FAILURE;
        }

        $this->info("All {$list->count()} tenant database(s) migrated.");

        return self::SUCCESS;
    }

    /** Cafes from before step 2.4: make real tables of their floor plans, once. */
    private function createTables(TenantManager $tenants, Tenant $tenant): void
    {
        $created = $tenants->run($tenant, fn () => app(FloorPlanTables::class)->createFirst($tenant));
        if ($created) {
            $this->info("    created {$created} tables from the floor plans");
        }
    }
}
