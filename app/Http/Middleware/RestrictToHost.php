<?php

namespace App\Http\Middleware;

use App\Tenancy\HostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve a route only on certain hosts: route middleware "host:tenant",
 * "host:admin", "host:central" (several: "host:tenant,admin").
 *
 * On other hosts the route does not exist (404). Without configured domains
 * (legacy) and on local fallback hosts every route stays available, as before.
 */
class RestrictToHost
{
    public function handle(Request $request, Closure $next, string ...$allowed): Response
    {
        $context = app()->bound('tenancy.context') ? app('tenancy.context') : HostResolver::LEGACY;

        if (in_array($context, [HostResolver::LEGACY, HostResolver::FALLBACK], true)) {
            return $next($request);
        }

        if (! in_array($context, $allowed, true)) {
            abort(404);
        }

        return $next($request);
    }
}
