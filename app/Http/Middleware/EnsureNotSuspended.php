<?php

namespace App\Http\Middleware;

use App\Domain\Membership\Leaving;
use App\Domain\Team\Acting;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\SpaController;
use App\Support\AppVersion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suspension ends a member's access at once, on every web and signed-in API
 * request. They stay logged in, and may log in again, but only to read that they
 * are suspended, to write to support and to log out (user decision 2026-12-25).
 * A suspended admin gets nothing.
 */
class EnsureNotSuspended
{
    /** What a suspended member's app can still ask. */
    private const OPEN = ['api.v1.me', 'api.v1.me.brand', 'api.v1.support.suspended'];

    public function handle(Request $request, Closure $next): Response
    {
        // On a brand's team: the brand they are working for, or they themselves.
        $acting = ($signedIn = $request->user()) ? Acting::for($signedIn) : null;
        $login = $acting?->login;
        $user = $login?->isSuspended() ? $login : $acting?->account;

        if (! $user?->isSuspended()) {
            // A paused member who signs in again is back (pausing signed them out
            // everywhere, so any signed-in request means a new sign-in).
            if ($user?->paused_at !== null) {
                app(Leaving::class)->resume($user);
            }

            return $next($request);
        }

        // An iPhone build without the page that says so: logged out, and refused at the next login.
        if ($login->currentAccessToken() instanceof PersonalAccessToken && ! AppVersion::atLeast($request, AppVersion::SAYS_SUSPENDED)) {
            return response()->json(['message' => w('Unauthenticated.')], 401);
        }

        if ($request->routeIs('logout', 'api.v1.auth.logout') || ($user->mayLogIn() && $request->routeIs(self::OPEN))) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => ['code' => 'account_suspended', 'message' => $user->suspendedMessage()]], 403);
        }

        if ($user->mayLogIn()) {
            // The web app itself, which then shows the page that says so.
            abort_unless(in_array($request->route()?->getControllerClass(), [SpaController::class, PublicProfileController::class], true), 404);

            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect(AdminSession::isAdmin($request) ? '/admin' : '/login');
    }
}
