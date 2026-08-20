<?php

namespace App\Http\Controllers;

use App\Models\BrandProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public-facing brand profile page — theme-source/page-profile-1.html's
 * pattern, the brand-side analog of InfluencerProfileController::show()
 * (which does the same thing in the opposite direction: a brand viewing
 * an influencer). Reached via /{username} (PublicProfileController),
 * a route deliberately outside the auth/profile.completed middleware —
 * this page works like a normal public profile (LinkedIn/Instagram-
 * style), viewable by a guest, an influencer, another brand, or the
 * brand itself (self-view, via the sidebar's "My Profile" link — read-
 * only, no apply UI, since a brand can't apply to its own campaigns).
 * Only an authenticated influencer (not self, obviously) gets tappable
 * campaign cards that open campaign-detail-sheet.blade.php to apply —
 * identical mechanics to influencer/discover.blade.php.
 */
class BrandProfileController extends Controller
{
    public function show(Request $request, BrandProfile $brandProfile): View|RedirectResponse
    {
        $user = $request->user();
        $isSelfView = $user && $user->id === $brandProfile->user_id;
        $canApply = $user && $user->account_type === 'influencer' && ! $isSelfView;

        // A mid-onboarding brand navigating directly to their own /
        // {username} (this route sits deliberately outside profile.
        // completed, so nothing else catches this) used to just 404 —
        // same redirect target EnsureProfileCompleted itself uses for an
        // incomplete brand profile, so this doesn't invent a second path.
        if ($isSelfView && ! $brandProfile->profile_completed_at) {
            return redirect()->route('brand.onboarding.location');
        }

        abort_unless($brandProfile->profile_completed_at, 404);

        $brandProfile->load('locations');

        $today = now()->toDateString();

        // Same "still has at least one bookable date" test
        // CampaignDiscoveryController/InfluencerProfileController::campaigns()
        // already use — a campaign with nothing left to book isn't
        // meaningful to show here either.
        $campaigns = $brandProfile->campaigns()
            ->where('status', 'active')
            ->whereHas('offers', fn ($query) => $query->whereDate('visit_window_end', '>=', $today))
            ->orderByDesc('is_featured')
            ->latest()
            ->get();

        return view('brand.profile.show', [
            'brandProfile' => $brandProfile,
            'isSelfView' => $isSelfView,
            'canApply' => $canApply,
            'location' => $brandProfile->locations->first(),
            'activeCampaignsCount' => $campaigns->count(),
            'completedCollabsCount' => $brandProfile->completedCollaborationsCount(),
            'replyTimeLabel' => $brandProfile->averageReplyTimeLabel(),
            'reputationBadge' => $brandProfile->reputationBadge(),
            'campaigns' => $campaigns,
        ]);
    }
}
