<?php

namespace App\Http\Middleware;

use App\Domain\Site\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admins in the admin, members on the website, each with a session of their own
 * (AdminSession). Signed out, /admin is the admins' login and every page below
 * it leads there. Registered for every page in bootstrap/app.php.
 */
class EnsureAdminConfinement
{
    /** An admin's way past the closed door (ClosedForNow): the website doesn't know them otherwise. */
    public const PASS = 'open-for-admin';

    public function handle(Request $request, Closure $next): Response
    {
        $isAdmin = $request->user()?->account_type === 'admin';

        if (! AdminSession::isAdmin($request)) {
            if ($isAdmin && ! $request->routeIs('logout')) {
                // Logged in on the website before the admin had a login of its own.
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();
            }

            return $next($request);
        }

        if ($isAdmin) {
            if (Maintenance::isOn()) {
                Cookie::queue(self::PASS, (string) $request->user()->id, 12 * 60, '/');
            }

            return $next($request);
        }
        if ($request->routeIs('admin.login', 'admin.login.*')) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }
        if ($request->isMethod('GET')) {
            if ($request->is('admin')) {
                return response()->view('admin.login')->header('Cache-Control', 'no-store');
            }
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('admin.dashboard');
    }
}
