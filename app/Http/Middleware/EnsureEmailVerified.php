<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerified
{
    /**
     * Handle an incoming request.
     *
     * account_status is this app's own source of truth for "has completed
     * OTP verification" (never Fortify's email_verified_at — see
     * EmailVerificationService). A logged-in, unverified user (status 0)
     * is bounced back to '/', which renders the blocking, non-dismissable
     * OTP sheet (home/guest.blade.php) — this is what actually keeps
     * every other page unreachable, since the client-side sheet alone
     * can't stop a direct URL visit.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->account_status < 1) {
            return redirect()->route('home');
        }

        return $next($request);
    }
}
