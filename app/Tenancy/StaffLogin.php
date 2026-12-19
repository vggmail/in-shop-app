<?php

namespace App\Tenancy;

use Illuminate\Http\Request;

/**
 * The address of the login for the panel: /login/{key}. /login alone does not exist, so a
 * visitor of the storefront cannot find the login by guessing.
 *
 * Every cafe and the Super Admin panel have a key of their own. It is made
 * from the name and APP_KEY, so nothing is stored; it changes only when
 * APP_KEY does. Shown on the Super Admin's tenant page, in the welcome mail
 * and by: php artisan login:links
 *
 * The password protects the panel. The hidden address only keeps strangers away.
 */
class StaffLogin
{
    /** Set on a device once somebody was logged in there (see knowsDevice()). */
    public const COOKIE = 'login_device';

    /** Name of the Super Admin panel; can never be a subdomain. */
    public const PANEL = '@admin';

    public function key(string $name): string
    {
        return substr(hash_hmac('sha256', 'staff-login|'.strtolower($name), (string) config('app.key')), 0, 12);
    }

    /** Key of the site this request is for. */
    public function currentKey(): string
    {
        if (app()->bound('tenancy.context') && app('tenancy.context') === HostResolver::ADMIN) {
            return $this->key(self::PANEL);
        }

        return $this->key(app()->bound('tenant') ? (string) app('tenant')->subdomain : '');
    }

    public function path(string $name): string
    {
        return '/login/'.$this->key($name);
    }

    public function urlForCafe(string $subdomain): string
    {
        return app(TenantManager::class)->urlFor($subdomain, $this->path($subdomain));
    }

    /**
     * Whether a visitor without a login may be sent to the login page. Everybody
     * else gets "not found", otherwise /cp would give the address away.
     */
    public function mayShowWay(Request $request): bool
    {
        return $this->knowsDevice($request) || $this->opensOnLogin();
    }

    /** Somebody logged in to this same site on this device before. */
    public function knowsDevice(Request $request): bool
    {
        $cookie = $request->cookie(self::COOKIE);

        return is_string($cookie) && hash_equals($this->currentKey(), $cookie);
    }

    /** A cafe without a storefront (e.g. the demo) starts on the login page. */
    private function opensOnLogin(): bool
    {
        $context = app()->bound('tenancy.context') ? app('tenancy.context') : HostResolver::LEGACY;

        return $context !== HostResolver::ADMIN && app()->bound('tenant') && app('tenant')->disable_home_page;
    }
}
