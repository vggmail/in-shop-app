<?php

namespace App\Http\Middleware;

use App\Tenancy\SignupLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The signup requests work only after the page was opened with a valid signup link. */
class EnsureSignupLink
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(SignupLink::class)->isOpen($request), 403, 'This signup link has expired. Please ask for a new one.');

        return $next($request);
    }
}
