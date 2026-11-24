<?php

namespace App\Http\Middleware;

use App\Support\AdminRoles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Inside /admin: the second sign-in step (when the admin turned it on), then what their role may do. */
class EnsureAdminAccess
{
    public const SESSION_KEY = 'admin_two_factor_passed';

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();

        if ($admin->hasTwoFactor() && (int) $request->session()->get(self::SESSION_KEY) !== (int) $admin->id && ! $request->routeIs('admin.two-factor.*')) {
            return redirect()->guest(route('admin.two-factor.challenge'));
        }

        abort_unless(AdminRoles::allows($admin, (string) $request->route()?->getName(), $request->isMethodSafe(), $request->route('user')), 403, 'Your admin role does not include this.');

        return $next($request);
    }
}
