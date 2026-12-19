<?php

namespace App\Http\Middleware;

use App\Tenancy\HostResolver;
use App\Tenancy\StaffLogin;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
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
        $this->keepSessionOnItsHost($request);

        [$context, $subdomain] = app(HostResolver::class)->resolve($request->getHost());

        // The demo cafe on the central host: everything there except the signup pages
        if ($context === HostResolver::CENTRAL && ! $this->isSignupPage($request) && ($demo = $this->openDemo())) {
            [$context, $subdomain] = [HostResolver::TENANT, $demo];
        }

        // A cafe's own domain, e.g. mycafe.com
        if (in_array($context, [HostResolver::UNKNOWN, HostResolver::FALLBACK], true) && ($own = $this->cafeOfDomain($request->getHost()))) {
            [$context, $subdomain] = [HostResolver::TENANT, $own];
        }

        app()->instance('tenancy.context', $context);

        switch ($context) {
            case HostResolver::LEGACY:
                return $this->handleLegacy($request, $next);

            case HostResolver::CENTRAL:
            case HostResolver::ADMIN:
                app(TenantManager::class)->initializeCentral();
                return $this->proceed($request, $next);

            case HostResolver::TENANT:
                $this->initializeTenant($subdomain);
                return $this->proceed($request, $next);

            case HostResolver::FALLBACK:
                $this->shareFallbackTenant();
                return $this->proceed($request, $next);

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
            return $this->proceed($request, $next);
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
            return $this->proceed($request, $next);
        }

        // Query the central Tenant model (on 'mysql' connection)
        try {
            $tenant = \App\Models\Tenant::on('mysql')->where('subdomain', $subdomain)->where('is_active', true)->first();
        } catch (\Exception $e) {
            // If query fails (e.g., missing columns/tables before migrations), allow utility paths to proceed
            if ($request->is('run-migrate') || $request->is('fix-storage') || $request->is('optimize') || $request->is('clear-cache')) {
                $this->shareFallbackTenant();
                return $this->proceed($request, $next);
            }
            throw $e;
        }

        $this->guardTenant($tenant, $subdomain);

        // Switch the 'tenant' connection to this tenant's database and make it the default
        app(TenantManager::class)->initialize($tenant);
        app()->instance('is_tenant_subdomain', true);

        return $this->proceed($request, $next);
    }

    /**
     * A session belongs to the host it began on. All hosts share the session
     * storage and the key, and a login is only a user id: without this, the
     * cookie of user 1 of a cafe, copied to another host, is user 1 there,
     * on the admin host the Super Admin.
     */
    private function keepSessionOnItsHost(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $host = strtolower($request->getHost());
        $owner = $session->get('tenancy.host');

        // A login without a host is from before this check: log in once more
        if ($owner !== $host && ($owner !== null || $session->has(Auth::guard('web')->getName()))) {
            $session->invalidate();
        }

        $session->put('tenancy.host', $host);
    }

    private function isSignupPage(Request $request): bool
    {
        return in_array('host:central', $request->route()?->gatherMiddleware() ?? [], true);
    }

    /** Subdomain of the demo cafe on the central host, if it exists and is open. */
    private function openDemo(): ?string
    {
        $subdomain = app(HostResolver::class)->demoSubdomain();
        $demo = $subdomain ? \App\Models\Tenant::on('mysql')->where('subdomain', $subdomain)->where('is_active', true)->first() : null;

        return $demo && ! $demo->expires_at?->isPast() ? $subdomain : null;
    }

    /** The site is known now: route('login') etc. get its login key by themselves. */
    private function proceed(Request $request, Closure $next): Response
    {
        URL::defaults(['loginKey' => app(StaffLogin::class)->currentKey()]);

        return $next($request);
    }

    /** Subdomain of the cafe with this custom domain, with or without www. */
    private function cafeOfDomain(string $host): ?string
    {
        $host = preg_replace('/^www\./', '', rtrim(strtolower($host), '.'));

        if (! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        return \App\Models\Tenant::on('mysql')->where('custom_domain', $host)->value('subdomain');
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
