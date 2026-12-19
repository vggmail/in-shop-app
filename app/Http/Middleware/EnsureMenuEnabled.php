<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the pages of a menu that the Super Admin has switched off for this cafe: menu:payroll.
 * With several menus, one that is on is enough: menu:orders,pos (the POS prints bills too).
 */
class EnsureMenuEnabled
{
    public function handle(Request $request, Closure $next, string ...$menus): Response
    {
        abort_unless(Tenant::menuOpen(...$menus), 403, 'This menu is switched off for your cafe. Please contact the platform admin.');

        return $next($request);
    }
}
