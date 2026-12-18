<?php

namespace Tests\Unit\Tenancy;

use App\Tenancy\HostResolver;
use Tests\TestCase;

class HostResolverTest extends TestCase
{
    private function configure(array $overrides = []): HostResolver
    {
        config(array_merge([
            'tenancy.base_domain' => 'ovinfinity.com',
            'tenancy.central_host' => 'posapp.ovinfinity.com',
            'tenancy.admin_host' => 'admin.ovinfinity.com',
            'tenancy.local_fallback' => false,
        ], $overrides));

        return new HostResolver();
    }

    public function test_without_configured_domains_everything_is_legacy(): void
    {
        config(['tenancy.base_domain' => '', 'tenancy.central_host' => '', 'tenancy.admin_host' => '']);
        $resolver = new HostResolver();

        $this->assertFalse($resolver->configured());
        $this->assertSame([HostResolver::LEGACY, null], $resolver->resolve('cafe1.ovinfinity.com'));
        $this->assertSame([HostResolver::LEGACY, null], $resolver->resolve('admin.ovinfinity.com'));
    }

    public function test_one_missing_domain_keeps_legacy_mode(): void
    {
        $resolver = $this->configure(['tenancy.admin_host' => '']);

        $this->assertSame([HostResolver::LEGACY, null], $resolver->resolve('posapp.ovinfinity.com'));
    }

    public function test_central_and_admin_hosts(): void
    {
        $resolver = $this->configure();

        $this->assertSame([HostResolver::CENTRAL, null], $resolver->resolve('posapp.ovinfinity.com'));
        $this->assertSame([HostResolver::ADMIN, null], $resolver->resolve('admin.ovinfinity.com'));
        $this->assertSame([HostResolver::ADMIN, null], $resolver->resolve('ADMIN.ovinfinity.com.'), 'case and trailing dot');
    }

    public function test_cafe_subdomains(): void
    {
        $resolver = $this->configure();

        $this->assertSame([HostResolver::TENANT, 'cafe1'], $resolver->resolve('cafe1.ovinfinity.com'));
        $this->assertSame([HostResolver::TENANT, 'my-cafe'], $resolver->resolve('My-Cafe.ovinfinity.com'));
    }

    public function test_reserved_nested_and_foreign_hosts_are_unknown(): void
    {
        $resolver = $this->configure();

        foreach ([
            'www.ovinfinity.com',          // company site
            'mail.ovinfinity.com',         // reserved
            'cpanel.ovinfinity.com',       // reserved
            'ovinfinity.com',              // bare domain
            'a.cafe1.ovinfinity.com',      // nested
            '-cafe.ovinfinity.com',        // invalid label
            'cafe1.evil-ovinfinity.com',   // look-alike domain
            'cafe1.example.com',
            '127.0.0.1',
            'localhost',
        ] as $host) {
            $this->assertSame([HostResolver::UNKNOWN, null], $resolver->resolve($host), $host);
        }
    }

    public function test_unknown_hosts_fall_back_only_when_enabled(): void
    {
        $resolver = $this->configure(['tenancy.local_fallback' => true]);

        $this->assertSame([HostResolver::FALLBACK, null], $resolver->resolve('127.0.0.1'));
        $this->assertSame([HostResolver::FALLBACK, null], $resolver->resolve('localhost'));
        // A reserved subdomain is never a cafe, fallback or not
        $this->assertNotSame(HostResolver::TENANT, $resolver->resolve('mail.ovinfinity.com')[0]);
    }

    public function test_central_and_admin_labels_are_always_reserved(): void
    {
        $resolver = $this->configure([
            'tenancy.central_host' => 'go.ovinfinity.com',
            'tenancy.admin_host' => 'panel.ovinfinity.com',
            'tenancy.reserved_subdomains' => ['www'],
        ]);

        $this->assertTrue($resolver->isReserved('go'));
        $this->assertTrue($resolver->isReserved('PANEL'));
        $this->assertTrue($resolver->isReserved('www'));
        $this->assertFalse($resolver->isReserved('cafe1'));
        $this->assertSame([HostResolver::CENTRAL, null], $resolver->resolve('go.ovinfinity.com'));
    }

    public function test_default_reserved_list_covers_platform_and_hosting_names(): void
    {
        $resolver = $this->configure();

        foreach (['admin', 'posapp', 'www', 'mail', 'webmail', 'cpanel', 'ftp', 'api', 'staging'] as $name) {
            $this->assertTrue($resolver->isReserved($name), $name);
        }
    }
}
