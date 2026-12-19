<?php

namespace App\Http\Middleware;

use App\Tenancy\StaffLogin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The login pages exist only at their own hidden address (App\Tenancy\StaffLogin). */
class EnsureStaffLoginKey
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(hash_equals(app(StaffLogin::class)->currentKey(), (string) $request->route('loginKey')), 404);

        $request->route()->forgetParameter('loginKey');

        return $next($request);
    }
}
