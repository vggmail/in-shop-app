<?php

namespace App\Http\Middleware;

use App\Tenancy\HostResolver;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    /**
     * Handle an incoming request.
     *
     * The resolved context ('central', 'admin', 'tenant', 'fallback' or
     * 'legacy') is bound as app('tenancy.context') for the RestrictToHost
     * middleware. See config/tenancy.php.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        [$context, $subdomain] = app(HostResolver::class)->resolve($request->getHost());

        app()->instance('tenancy.context', $context);

        switch ($context) {
            case HostResolver::LEGACY:
                return $this->handleLegacy($request, $next);

            case HostResolver::CENTRAL:
            case HostResolver::ADMIN:
                app(TenantManager::class)->initializeCentral();
                return $next($request);

            case HostResolver::TENANT:
                $this->initializeTenant($subdomain);
                return $next($request);

            case HostResolver::FALLBACK:
                $this->shareFallbackTenant();
                return $next($request);

            default:
                abort(404);
        }
    }

    /**
     * Behaviour from before the domains were configured: every subdomain is a
     * cafe, and hosts without one use the first tenant.
     */
    private function handleLegacy(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $parts = explode('.', $host);
        $subdomain = null;

        // Skip IP addresses (e.g., 127.0.0.1) for DB switching, but still share tenant info
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->shareFallbackTenant();
            return $next($request);
        }

        // Strip www. prefix if present
        if (count($parts) > 0 && $parts[0] === 'www') {
            array_shift($parts);
        }

        if (count($parts) >= 1) {
            // Handle single-word hosts (e.g., http://retail/) where count is 1
            if (count($parts) === 1 && $parts[0] !== 'localhost' && $parts[0] !== '127') {
                $subdomain = $parts[0];
            }
            // Handle multi-part hosts (e.g., retail.domain.com or retail.localhost)
            else if (count($parts) >= 2) {
                if ($parts[0] !== 'localhost' && $parts[0] !== '127') {
                    $subdomain = $parts[0];
                }
            }
        }

        // If no subdomain identified (bare localhost or www), share fallback and continue
        if (!$subdomain) {
            $this->shareFallbackTenant();
            return $next($request);
        }

        // Query the central Tenant model (on 'mysql' connection)
        try {
            $tenant = \App\Models\Tenant::on('mysql')->where('subdomain', $subdomain)->where('is_active', true)->first();
        } catch (\Exception $e) {
            // If query fails (e.g., missing columns/tables before migrations), allow utility paths to proceed
            if ($request->is('run-migrate') || $request->is('fix-storage') || $request->is('optimize') || $request->is('clear-cache')) {
                $this->shareFallbackTenant();
                return $next($request);
            }
            throw $e;
        }

        $this->guardTenant($tenant, $subdomain);

        // Switch the 'tenant' connection to this tenant's database and make it the default
        app(TenantManager::class)->initialize($tenant);
        app()->instance('is_tenant_subdomain', true);

        return $next($request);
    }

    private function initializeTenant(string $subdomain): void
    {
        $tenant = \App\Models\Tenant::on('mysql')->where('subdomain', $subdomain)->where('is_active', true)->first();

        $this->guardTenant($tenant, $subdomain);

        app(TenantManager::class)->initialize($tenant);
        app()->instance('is_tenant_subdomain', true);
    }

    private function guardTenant(?\App\Models\Tenant $tenant, string $subdomain): void
    {
        if (!$tenant) {
            abort(404, "Shop '$subdomain' not found or inactive.");
        }

        // Check for expiry
        if ($tenant->expires_at && $tenant->expires_at->isPast()) {
            abort(403, "Your subscription for '$subdomain' has expired. Please contact the administrator.");
        }
    }

    /**
     * Share a fallback tenant (first record) for local dev / no-subdomain scenarios.
     */
    private function shareFallbackTenant(): void
    {
        try {
            $tenant = \App\Models\Tenant::on('mysql')->first();
            if ($tenant) {
                app(TenantManager::class)->initialize($tenant);
            }
        } catch (\Exception $e) {
            // Silently fail if tenants table doesn't exist
        }
    }
}
