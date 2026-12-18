<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Single place that knows how a tenant maps to its database and how to
 * switch the application into that tenant's context.
 *
 * Used by the IdentifyTenant middleware, console commands and tests, so all
 * of them resolve tenant databases exactly the same way.
 */
class TenantManager
{
    /**
     * Database name prefix for tenant databases.
     *
     * Uses config('database.tenant_prefix'); when empty, falls back to the
     * cPanel convention of deriving it from the MySQL username (e.g. "ovinfc6a_").
     */
    public function prefix(): string
    {
        $prefix = (string) config('database.tenant_prefix', '');

        if ($prefix === '') {
            $dbUsername = (string) config('database.connections.mysql.username', '');
            if (str_contains($dbUsername, '_')) {
                $prefix = explode('_', $dbUsername)[0] . '_';
            }
        }

        return $prefix;
    }

    public function databaseNameFor(Tenant $tenant): string
    {
        $dbName = $this->prefix() . $tenant->subdomain;

        if ($dbName === 'localhost') {
            $dbName = config('database.connections.mysql.database');
        }

        return $dbName;
    }

    /**
     * Point the "tenant" connection at the tenant's database, make it the
     * default connection and bind the tenant into the container.
     */
    public function initialize(Tenant $tenant): void
    {
        $dbName = $this->databaseNameFor($tenant);

        Config::set('database.connections.tenant.database', $dbName);
        DB::purge('tenant');
        DB::reconnect('tenant');
        DB::setDefaultConnection('tenant');

        $this->scopePermissionCache($dbName);

        app()->instance('tenant', $tenant);
        view()->share('tenant_info', $tenant);
    }

    /**
     * Central site / Super Admin panel: work on the central database.
     *
     * The central database also holds the "localhost" tenant record; when it
     * exists it is bound as the current tenant, as the old fallback did.
     */
    public function initializeCentral(): void
    {
        $dbName = (string) config('database.connections.mysql.database');

        Config::set('database.connections.tenant.database', $dbName);
        DB::purge('tenant');
        DB::setDefaultConnection('tenant');

        $this->scopePermissionCache($dbName);

        try {
            $tenant = Tenant::on('mysql')->where('subdomain', 'localhost')->first();
        } catch (\Throwable $e) {
            $tenant = null; // tenants table missing before the first migration
        }

        if ($tenant) {
            app()->instance('tenant', $tenant);
            view()->share('tenant_info', $tenant);
        }
    }

    /**
     * Root URL of a cafe, e.g. https://cafe1.ovinfinity.com
     *
     * With domains configured it uses the base domain plus the current
     * request's scheme and port (so posapp.localhost:8000 links to
     * cafe1.localhost:8000). Otherwise the old APP_URL rule is kept.
     */
    public function urlFor(string $subdomain, string $path = ''): string
    {
        $resolver = app(HostResolver::class);
        $path = $path === '' ? '' : '/'.ltrim($path, '/');

        if ($resolver->configured()) {
            $request = request();
            $scheme = $request->getScheme();
            $port = (int) $request->getPort();
            $standard = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

            return $scheme.'://'.$subdomain.'.'.$resolver->baseDomain().($standard || ! $port ? '' : ':'.$port).$path;
        }

        $parsedUrl = parse_url((string) config('app.url', 'http://localhost'));
        $host = $parsedUrl['host'] ?? 'localhost';
        if (str_starts_with($host, 'retail.')) {
            $host = substr($host, 7);
        }
        $scheme = $parsedUrl['scheme'] ?? 'http';
        $port = isset($parsedUrl['port']) ? ':'.$parsedUrl['port'] : '';

        return "{$scheme}://{$subdomain}.{$host}{$port}{$path}";
    }

    /**
     * Roles/permissions live in each tenant database, but Spatie caches them
     * under one global cache key. Give every tenant database its own key and
     * drop permissions already loaded in memory for another tenant, so one
     * cafe's roles can never be applied to another cafe.
     */
    public function scopePermissionCache(string $dbName): void
    {
        Config::set('permission.cache.key', 'spatie.permission.cache.'.$dbName);

        $this->refreshPermissionRegistrar();
    }

    /**
     * Remember the current database context, to put it back with restore()
     * after temporarily working in another tenant's database.
     *
     * @return array{default: string, database: mixed, cache_key: mixed, tenant: mixed}
     */
    public function snapshot(): array
    {
        return [
            'default' => DB::getDefaultConnection(),
            'database' => config('database.connections.tenant.database'),
            'cache_key' => config('permission.cache.key'),
            'tenant' => app()->bound('tenant') ? app('tenant') : null,
        ];
    }

    /** @param array{default: string, database: mixed, cache_key: mixed, tenant: mixed} $state */
    public function restore(array $state): void
    {
        Config::set('database.connections.tenant.database', $state['database']);
        DB::purge('tenant');
        DB::setDefaultConnection($state['default']);

        Config::set('permission.cache.key', $state['cache_key']);
        $this->refreshPermissionRegistrar();

        if ($state['tenant']) {
            app()->instance('tenant', $state['tenant']);
        }
    }

    /** Do something in a cafe's database, then return to the current one. */
    public function run(Tenant $tenant, \Closure $work): mixed
    {
        $state = $this->snapshot();
        $this->initialize($tenant);

        try {
            return $work();
        } finally {
            $this->restore($state);
        }
    }

    private function refreshPermissionRegistrar(): void
    {
        if (app()->resolved(PermissionRegistrar::class)) {
            $registrar = app(PermissionRegistrar::class);
            $registrar->initializeCache();
            $registrar->clearPermissionsCollection();
        }
    }
}
