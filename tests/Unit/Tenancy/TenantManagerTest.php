<?php

namespace Tests\Unit\Tenancy;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Tests\TestCase;

class TenantManagerTest extends TestCase
{
    private function tenant(string $subdomain): Tenant
    {
        return (new Tenant())->forceFill(['subdomain' => $subdomain]);
    }

    public function test_database_name_is_prefix_plus_subdomain(): void
    {
        config(['database.tenant_prefix' => 'ovinfc6a_']);

        $this->assertSame('ovinfc6a_cafe1', app(TenantManager::class)->databaseNameFor($this->tenant('cafe1')));
    }

    public function test_prefix_is_derived_from_cpanel_db_username_when_not_configured(): void
    {
        config([
            'database.tenant_prefix' => '',
            'database.connections.mysql.username' => 'ovinfc6a_appuser',
        ]);

        $this->assertSame('ovinfc6a_', app(TenantManager::class)->prefix());
    }

    public function test_no_prefix_when_not_configured_and_username_has_no_underscore(): void
    {
        config([
            'database.tenant_prefix' => '',
            'database.connections.mysql.username' => 'root',
        ]);

        $this->assertSame('cafe1', app(TenantManager::class)->databaseNameFor($this->tenant('cafe1')));
    }

    public function test_localhost_maps_to_central_database(): void
    {
        config([
            'database.tenant_prefix' => '',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.database' => 'central_db',
        ]);

        $this->assertSame('central_db', app(TenantManager::class)->databaseNameFor($this->tenant('localhost')));
    }

    public function test_cafe_url_uses_base_domain_and_current_port_when_domains_are_configured(): void
    {
        config([
            'tenancy.base_domain' => 'ovinfinity.com',
            'tenancy.central_host' => 'posapp.ovinfinity.com',
            'tenancy.admin_host' => 'admin.ovinfinity.com',
        ]);

        $this->app->instance('request', \Illuminate\Http\Request::create('https://posapp.ovinfinity.com/auth/signup/register'));
        $this->assertSame('https://cafe1.ovinfinity.com/login', app(TenantManager::class)->urlFor('cafe1', '/login'));

        config(['tenancy.base_domain' => 'localhost', 'tenancy.central_host' => 'posapp.localhost', 'tenancy.admin_host' => 'admin.localhost']);
        $this->app->instance('request', \Illuminate\Http\Request::create('http://posapp.localhost:8000/signup'));
        $this->assertSame('http://cafe1.localhost:8000', app(TenantManager::class)->urlFor('cafe1'));
    }

    public function test_cafe_url_keeps_the_app_url_rule_without_configured_domains(): void
    {
        config(['tenancy.base_domain' => '', 'tenancy.central_host' => '', 'tenancy.admin_host' => '']);

        config(['app.url' => 'https://retail.ovinfinity.com']);
        $this->assertSame('https://cafe1.ovinfinity.com/login', app(TenantManager::class)->urlFor('cafe1', 'login'));

        config(['app.url' => 'http://localhost:8000']);
        $this->assertSame('http://cafe1.localhost:8000', app(TenantManager::class)->urlFor('cafe1'));
    }
}
