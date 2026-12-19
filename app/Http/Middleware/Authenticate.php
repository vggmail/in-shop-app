<?php

namespace App\Http\Middleware;

use App\Tenancy\StaffLogin;
use Closure;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class Authenticate extends Middleware
{
    public function handle($request, Closure $next, ...$guards)
    {
        $this->authenticate($request, $guards);

        // Remember the device: when the login ends, it is sent to the login page instead of "not found"
        $login = app(StaffLogin::class);
        if ($request->hasSession() && ! $login->knowsDevice($request)) {
            Cookie::queue(Cookie::make(StaffLogin::COOKIE, $login->currentKey(), 60 * 24 * 365));
        }

        return $next($request);
    }

    /** Strangers get "not found": a redirect would give the address of the login away. */
    protected function unauthenticated($request, array $guards)
    {
        abort_unless($request->expectsJson() || app(StaffLogin::class)->mayShowWay($request), 404);

        parent::unauthenticated($request, $guards);
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}
