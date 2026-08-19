<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class LoginResponse implements LoginResponseContract
{
    /**
     * Brands land on their Campaigns list right after logging in (their
     * actual "home" screen) rather than the Dashboard tab — everyone else
     * keeps Fortify's own default redirect (Fortify::redirects('login'),
     * i.e. "/"). EnsureProfileCompleted still runs on the request this
     * redirects to, same as it would for any other route, so a brand
     * without a completed profile is transparently bounced to onboarding
     * first — this doesn't need to duplicate that check itself.
     */
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();

        // Checked first — an admin has no campaigns/dashboard in the
        // main app at all, and EnsureAdminConfinement would just bounce
        // them straight to /admin on the very next request anyway; this
        // just skips that extra round-trip.
        if ($user && $user->account_type === 'admin') {
            return redirect()->intended(route('admin.dashboard'));
        }

        if ($user && $user->account_type === 'brand') {
            return redirect()->intended(route('brand.campaigns.index'));
        }

        return redirect()->intended(Fortify::redirects('login'));
    }
}
