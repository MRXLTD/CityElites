<?php

namespace App\Http\Controllers;

use App\Models\User;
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
    public function show(Request $request, string $username): View|RedirectResponse
    {
        $user = User::where('username', $username)->firstOrFail();

        if ($user->account_type === 'brand') {
            abort_unless($user->brandProfile, 404);

            return app(BrandProfileController::class)->show($request, $user->brandProfile);
        }

        abort_unless($user->influencerProfile, 404);

        return app(InfluencerProfileController::class)->show($request, $user->influencerProfile);
    }
}
