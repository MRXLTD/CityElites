<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the admin environment and the brand/influencer app completely
 * separate, in both directions — the ONLY thing they share is the login
 * form itself (see LoginResponse, which routes an admin straight to
 * /admin on success). Registered globally in bootstrap/app.php (not as a
 * per-route-group alias like profile.completed/email.verified) since it
 * needs to run on every request regardless of which app a URL belongs to.
 */
class EnsureAdminConfinement
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // Logout stays reachable regardless of account type — same
        // allowlist precedent as EnsureEmailVerified's own "/menu/main, so
        // logout stays reachable" exception. Without this, an admin
        // submitting the logout form gets redirected straight back to
        // /admin.dashboard by the check below (this middleware runs before
        // the logout controller ever destroys the session), so the button
        // silently never logged them out.
        if ($request->routeIs('logout')) {
            return $next($request);
        }

        $isAdminRoute = $request->is('admin') || $request->is('admin/*');

        if ($user->account_type === 'admin' && ! $isAdminRoute) {
            return redirect()->route('admin.dashboard');
        }

        // 404, not 403 — a non-admin hitting /admin/* shouldn't learn
        // this area even exists.
        if ($user->account_type !== 'admin' && $isAdminRoute) {
            abort(404);
        }

        return $next($request);
    }
}
