<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suspension ends a member's access at once, not just at the next login.
 * Suspending already revokes sessions and tokens (User::signOutEverywhere);
 * this is the guard behind it, on every web and signed-in API request.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        // A paused member who signs in again is back (pausing signed them out
        // everywhere, so any signed-in request means a new sign-in).
        if ($request->user()?->paused_at !== null) {
            app(\App\Domain\Membership\Leaving::class)->resume($request->user());
        }

        if (! $request->user()?->isSuspended() || $request->routeIs('logout', 'api.v1.auth.logout')) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => 'Your account has been suspended.']], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
