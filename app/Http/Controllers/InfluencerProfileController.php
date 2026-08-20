<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AppNotification;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public influencer profile page — theme-source/page-profile-1.html,
 * reached via /{username} (PublicProfileController) as well as by
 * tapping an applicant's name/photo in application-detail-sheet.blade.php.
 * Deliberately public (route sits outside auth/profile.completed) — works
 * like a normal public profile, viewable by a guest, another influencer,
 * a brand, or the influencer themselves (self-view, via the sidebar's
 * "My Profile" link). Also owns the "proactive Offer" flow off that same
 * profile page for an authenticated (non-self) brand viewer: sees their
 * own active campaigns/offers as accordions and can invite this specific
 * influencer to a specific offer directly, without waiting for the
 * influencer to apply themselves — explicit request, "a proactive method
 * for brands to offer specific offers to influencers from their profile
 * page".
 */
class InfluencerProfileController extends Controller
{
    public function show(Request $request, InfluencerProfile $influencerProfile): View|RedirectResponse
    {
        $user = $request->user();
        $isSelfView = $user && $user->id === $influencerProfile->user_id;
        $canOffer = $user && $user->account_type === 'brand' && ! $isSelfView;

        // Same self-view fix as BrandProfileController::show() — see its
        // comment. 'profile.complete' is the exact target
        // EnsureProfileCompleted itself redirects an incomplete influencer
        // to.
        if ($isSelfView && ! $influencerProfile->profile_completed_at) {
            return redirect()->route('profile.complete');
        }

        abort_unless($influencerProfile->profile_completed_at, 404);

        $influencerProfile->load(['user', 'locations.location', 'socials']);

        $completedApplications = Application::query()
            ->where('influencer_profile_id', $influencerProfile->id)
            ->completed()
            ->with('campaign')
            ->latest()
            ->paginate(9);

        return view('brand.influencers.show', [
            'influencerProfile' => $influencerProfile,
            'isSelfView' => $isSelfView,
            'canOffer' => $canOffer,
            'cities' => $influencerProfile->locations->pluck('location.name')->filter()->values(),
            'completedCount' => $influencerProfile->completedApplicationsCount(),
            'scorePercent' => $influencerProfile->collaborationScorePercent(),
            'reputationBadge' => $influencerProfile->reputationBadge(),
            'replyTimeLabel' => $influencerProfile->averageReplyTimeLabel(),
            'completedApplications' => $completedApplications,
        ]);
    }

    /**
     * Accordion sheet data — this brand's own active campaigns, each
     * with its still-bookable offers (visit_window_end today or later,
     * the same "still bookable" definition CampaignDiscoveryController
     * already uses for the influencer-facing discovery list), so the
     * two never drift on what counts as an offer worth showing.
     */
    public function campaigns(Request $request, InfluencerProfile $influencerProfile): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $brandProfile = $user->brandProfile;

        abort_unless($brandProfile, 404);

        $today = now()->toDateString();

        $campaigns = Campaign::query()
            ->where('brand_profile_id', $brandProfile->id)
            ->where('status', 'active')
            ->whereHas('offers', fn ($query) => $query->whereDate('visit_window_end', '>=', $today))
            ->with([
                'brandProfile.locations',
                'offers' => function ($query) use ($today) {
                    $query->whereDate('visit_window_end', '>=', $today)->orderBy('visit_window_start');
                },
                'offers.locations.brandLocation',
            ])
            ->orderBy('name')
            ->get();

        return response()->json([
            // setRelation('campaign', ...) first — Offer::eligibleLocations()
            // reads $this->campaign->brandProfile->locations for 'all'-mode
            // offers, and the inverse relation isn't set automatically just
            // because these offers arrived via Campaign::with('offers').
            'campaigns' => $campaigns->map(function (Campaign $campaign) {
                $campaign->offers->each(fn (Offer $offer) => $offer->setRelation('campaign', $campaign));

                return [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'feature_image_url' => $campaign->featureImageUrl(),
                    'offers' => $campaign->offers->map(fn (Offer $offer) => [
                        'id' => $offer->id,
                        'date_label' => $this->dateLabel($offer),
                        'is_specific_date' => $offer->isSpecificDate(),
                        'visit_window_start' => $offer->visit_window_start?->format('Y-m-d'),
                        'visit_window_end' => $offer->visit_window_end?->format('Y-m-d'),
                        'collaboration_type' => $offer->collaboration_type,
                        'spots_left' => $offer->effectiveRemainingSlots(),
                        'is_full' => $offer->isFull(),
                        'locations' => $offer->eligibleLocations()->map(fn ($loc) => [
                            'id' => $loc->id,
                            'label' => $loc->displayLabel(),
                        ])->values(),
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * Creates the brand-initiated invite — same Application row/table
     * the influencer's own apply flow uses (ApplicationController::
     * store()), just with initiated_by='brand' and status left at
     * 'pending' rather than jumping straight to 'accepted' — the
     * influencer still needs to actually agree to it (see the explicit
     * decision behind this: an "offer" implies the influencer still
     * chooses, it isn't an automatic booking). Surfaces to them on their
     * own Offers page like any other pending application.
     */
    public function invite(Request $request, InfluencerProfile $influencerProfile): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $brandProfile = $user->brandProfile;

        abort_unless($brandProfile, 404);

        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'offer_id' => ['required', 'integer', 'exists:offers,id'],
            'offer_location_id' => ['nullable', 'integer', 'exists:brand_locations,id'],
            // Always required, any value — a proactive invite can suggest
            // any date regardless of the offer's own shape, same
            // established precedent as VisitController::propose() having
            // no window constraint.
            'proposed_visit_date' => ['required', 'date'],
        ]);

        $campaign = Campaign::with('brandProfile.locations')->findOrFail($validated['campaign_id']);

        abort_unless($campaign->brand_profile_id === $brandProfile->id, 403);

        $offer = Offer::findOrFail($validated['offer_id']);

        abort_unless($offer->campaign_id === $campaign->id, 422);

        if (Application::where('influencer_profile_id', $influencerProfile->id)->where('campaign_id', $campaign->id)->exists()) {
            return response()->json([
                'message' => 'This influencer already has an application or invitation for this campaign.',
            ], 422);
        }

        // Same resolution as ApplicationController::store()'s own
        // apply-flow: auto-resolved when the offer only has one eligible
        // location; otherwise offer-invite-sheet.blade.php's Step 2 shows
        // the same location-pill picker the self-apply flow uses and
        // requires a choice before it will submit — this still fails safe
        // with a clear message rather than guessing if that's ever missing.
        $offer->setRelation('campaign', $campaign);
        $eligibleLocations = $offer->eligibleLocations();

        if ($eligibleLocations->count() === 1) {
            $offerLocationId = $eligibleLocations->first()->id;
        } elseif ($eligibleLocations->count() > 1) {
            if (!($validated['offer_location_id'] ?? null) || !$eligibleLocations->contains('id', $validated['offer_location_id'])) {
                return response()->json([
                    'message' => 'This offer has more than one location — please specify offer_location_id.',
                ], 422);
            }

            $offerLocationId = $validated['offer_location_id'];
        } else {
            return response()->json([
                'message' => 'This offer is not currently available at any location.',
            ], 422);
        }

        $application = Application::create([
            'influencer_profile_id' => $influencerProfile->id,
            'campaign_id' => $campaign->id,
            'offer_id' => $offer->id,
            'offer_location_id' => $offerLocationId,
            'proposed_visit_date' => $validated['proposed_visit_date'],
            'status' => 'pending',
            'initiated_by' => 'brand',
        ]);

        if ($influencerProfile->user) {
            AppNotification::send(
                recipient: $influencerProfile->user,
                type: 'offer_invite',
                title: $brandProfile->business_name,
                body: 'Sent you an offer: '.$offer->displayName(),
                url: route('offers.index', absolute: false),
                imageUrl: $brandProfile->profileImageUrl()
            );
        }

        // Conversation now created immediately, not deferred until the
        // influencer accepts/chats — explicit request: the brand is
        // navigated straight to it and can send exactly one opening
        // message (replacing the old free-text "personal message" field
        // this endpoint used to accept and store on the Application row
        // itself); Conversation::canUserSendMessage() enforces the
        // "one message, then locked until a decision" rule from there.
        $application->setRelation('campaign', $campaign);
        $conversation = Conversation::findOrCreateForApplication($application);

        return response()->json([
            'success' => true,
            'message' => 'Offer sent — the influencer will see it on their Offers page.',
            'conversation_url' => route('chats.show', $conversation->id),
        ]);
    }

    private function dateLabel(Offer $offer): string
    {
        if (!$offer->visit_window_start || !$offer->visit_window_end) {
            return '—';
        }

        if ($offer->isSpecificDate()) {
            return $offer->visit_window_start->format('M j, Y');
        }

        return $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
    }
}
