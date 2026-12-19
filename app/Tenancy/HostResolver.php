<?php

namespace App\Tenancy;

/**
 * Decides what a request host is: the central site, the Super Admin panel,
 * a cafe, or something else. Pure logic on config('tenancy'), no database.
 */
class HostResolver
{
    /** Domains are not configured: old behaviour, every route on every host. */
    public const LEGACY = 'legacy';

    /** posapp.ovinfinity.com: landing page and signup. */
    public const CENTRAL = 'central';

    /** admin.ovinfinity.com: platform Super Admin. */
    public const ADMIN = 'admin';

    /** {cafe}.ovinfinity.com */
    public const TENANT = 'tenant';

    /** Local development host (127.0.0.1, localhost): old fallback behaviour. */
    public const FALLBACK = 'fallback';

    /** Anything else, including reserved subdomains: 404. */
    public const UNKNOWN = 'unknown';

    public function configured(): bool
    {
        return $this->baseDomain() !== ''
            && config('tenancy.central_host') !== ''
            && config('tenancy.admin_host') !== '';
    }

    /**
     * @return array{0: string, 1: string|null} [context, cafe subdomain]
     */
    public function resolve(string $host): array
    {
        if (! $this->configured()) {
            return [self::LEGACY, null];
        }

        $host = rtrim(strtolower($host), '.');

        if ($host === config('tenancy.central_host')) {
            return [self::CENTRAL, null];
        }

        if ($host === config('tenancy.admin_host')) {
            return [self::ADMIN, null];
        }

        $suffix = '.'.$this->baseDomain();

        if (str_ends_with($host, $suffix)) {
            $label = substr($host, 0, -strlen($suffix));

            if ($this->isValidLabel($label) && ! $this->isReserved($label)) {
                return [self::TENANT, $label];
            }
        }

        return [config('tenancy.local_fallback') ? self::FALLBACK : self::UNKNOWN, null];
    }

    /**
     * Name of the demo cafe that shares the central host (tenancy.demo_on_central), or null.
     * The name stays reserved: only the Super Admin can create this cafe, not the signup.
     */
    public function demoSubdomain(): ?string
    {
        $suffix = '.'.$this->baseDomain();
        $host = (string) config('tenancy.central_host');

        if (! config('tenancy.demo_on_central') || ! $this->configured()
            || $host === config('tenancy.admin_host') || ! str_ends_with($host, $suffix)) {
            return null;
        }

        $label = substr($host, 0, -strlen($suffix));

        return $this->isValidLabel($label) ? $label : null;
    }

    /**
     * Whether a cafe may use this subdomain.
     */
    public function isReserved(string $subdomain): bool
    {
        $subdomain = strtolower($subdomain);

        return in_array($subdomain, $this->reservedSubdomains(), true);
    }

    /**
     * @return list<string>
     */
    public function reservedSubdomains(): array
    {
        $reserved = (array) config('tenancy.reserved_subdomains', []);

        foreach (['tenancy.central_host', 'tenancy.admin_host'] as $key) {
            $host = (string) config($key);
            $suffix = '.'.$this->baseDomain();
            if ($host !== '' && $this->baseDomain() !== '' && str_ends_with($host, $suffix)) {
                $reserved[] = substr($host, 0, -strlen($suffix));
            }
        }

        return array_values(array_unique($reserved));
    }

    public function baseDomain(): string
    {
        return (string) config('tenancy.base_domain', '');
    }

    /** A single DNS label: cafe1, my-cafe. Not "a.b", not empty. */
    private function isValidLabel(string $label): bool
    {
        return (bool) preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label);
    }
}
