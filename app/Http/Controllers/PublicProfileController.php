<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Unified public profile route — /{username} — dispatches to
 * BrandProfileController::show() or InfluencerProfileController::show()
 * depending on the resolved user's account_type, reusing their existing
 * guard/rendering logic rather than duplicating it (both already handle
 * the guest/self/other-account-type distinctions on their own).
 * Deliberately public: this route sits outside the auth/profile.completed
 * middleware group, since a profile page is meant to work like a normal
 * public profile (LinkedIn/Instagram-style) — visible to a guest, not
 * just a logged-in user.
 */
class PublicProfileController extends Controller
{
    public function show(Request $request, string $username): View|RedirectResponse|Response
    {
        // /BXXXX and /MXXXX: an account code leads to the profile.
        if (PublicCode::isCode($username)) {
            $owner = User::query()->where('code', $username)->whereIn('account_type', ['brand', 'influencer'])->firstOrFail();

            return redirect('/'.$owner->username, 301);
        }

        // Profiles live in the React app, public to guests too (user decision 2026-12-18).
        $exists = User::query()->where('username', $username)->whereIn('account_type', ['brand', 'influencer'])->whereNull('suspended_at')->whereNull('paused_at')->exists();

        return app(SpaController::class)->page($exists ? 200 : 404);
    }

    /** The retired Blade profile, at /classic/{username} where LEGACY_UI is on (reference only). */
    public function legacy(Request $request, string $username): View|RedirectResponse
    {
        abort_unless(config('app.legacy_ui'), 404);

        $user = User::where('username', $username)->firstOrFail();

        if ($user->account_type === 'brand') {
            abort_unless($user->brandProfile, 404);

            return app(BrandProfileController::class)->show($request, $user->brandProfile);
        }

        abort_unless($user->influencerProfile, 404);

        return app(InfluencerProfileController::class)->show($request, $user->influencerProfile);
    }
}
