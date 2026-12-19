<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only store admins (role "Admin") and Super Admins.
 *
 * Interim guard until fine-grained permissions (Phase 1.4) replace it.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Only store admins can access this page.');
        }

        return $next($request);
    }
}
