<?php

namespace App\Tenancy;

use App\Authorization\RolePermissionSync;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tables\FloorPlanTables;
use App\Tenancy\Provisioning\DatabaseProvisioner;
use App\Tenancy\Provisioning\ProvisioningException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Creates a new cafe from start to finish. Used by the public signup and by
 * the Super Admin "add tenant" form, so both create cafes the same way:
 *
 *   1. tenant record in the central database
 *   2. the cafe's own database (DatabaseProvisioner: MySQL or cPanel API)
 *   3. migrations, base data, default roles and permissions
 *   4. the owner's login, with the Admin role
 *
 * If any step fails the tenant record is removed again, so the same name can
 * be retried. A database that was already created is left in place (nothing
 * is ever dropped) and is reused by the retry.
 */
class TenantProvisioner
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly DatabaseProvisioner $databases,
    ) {
    }

    /**
     * @param  array<string, mixed>  $attributes  tenants table columns; 'subdomain' and 'name' required
     * @param  array{name: string, email: string, password: string, phone?: string|null}  $owner  plain-text password
     *
     * @throws ProvisioningException
     */
    public function provision(array $attributes, array $owner): ProvisionedTenant
    {
        // One cafe at a time: creating a database and running every migration is
        // heavy work for a shared MySQL server. Others wait up to a minute.
        $lock = Cache::lock('tenancy:provisioning', 600);

        try {
            $lock->block(60);
        } catch (LockTimeoutException $e) {
            throw new ProvisioningException('Another cafe is being set up right now. Please try again in a minute.', previous: $e);
        }

        try {
            return $this->provisionNow($attributes, $owner);
        } finally {
            $lock->release();
        }
    }

    private function provisionNow(array $attributes, array $owner): ProvisionedTenant
    {
        $attributes['subdomain'] = strtolower((string) $attributes['subdomain']);
        $attributes += ['is_active' => true];

        $tenant = Tenant::on('mysql')->create($attributes);
        $database = $this->tenants->databaseNameFor($tenant);
        $state = $this->tenants->snapshot();

        try {
            $this->databases->create($database);

            Config::set('database.connections.tenant.database', $database);
            DB::purge('tenant');
            DB::setDefaultConnection('tenant');
            $this->tenants->scopePermissionCache($database);

            $this->guardAgainstReusingACafeDatabase($database);

            Artisan::call('migrate', ['--database' => 'tenant', '--force' => true]);
            Artisan::call('db:seed', ['--database' => 'tenant', '--force' => true]);
            DB::setDefaultConnection('tenant'); // the seeder may have switched it back
            RolePermissionSync::run();
            app(FloorPlanTables::class)->createFirst($tenant);

            $adminRole = Role::on('tenant')->firstOrCreate(['name' => 'Admin']);

            $user = User::on('tenant')->create([
                'name' => $owner['name'],
                'email' => $owner['email'],
                'phone' => $owner['phone'] ?? null,
                'password' => Hash::make($owner['password']),
                'role_id' => $adminRole->id,
            ]);
        } catch (\Throwable $e) {
            $tenant->forceDelete();

            Log::error("Provisioning cafe '{$tenant->subdomain}' ({$database}) failed: ".$e->getMessage());

            throw $e instanceof ProvisioningException
                ? $e
                : new ProvisioningException("Setting up '{$tenant->subdomain}' failed: ".$e->getMessage(), previous: $e);
        } finally {
            $this->tenants->restore($state);
        }

        return new ProvisionedTenant($tenant, $user, $database);
    }

    /**
     * Never hand an existing cafe's database to a new owner: e.g. an archived
     * cafe whose record was removed but whose database still holds its data.
     * A database left by a failed signup has no users yet and is fine to reuse.
     */
    private function guardAgainstReusingACafeDatabase(string $database): void
    {
        if (Schema::connection('tenant')->hasTable('users')
            && DB::connection('tenant')->table('users')->exists()) {
            throw new ProvisioningException(
                "Database '{$database}' already belongs to a cafe (it has user accounts). Choose another subdomain."
            );
        }
    }
}
