<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Campaign;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApplicationController extends Controller
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibilityService
    ) {}

    /**
     * Campaign detail data for the shared campaign-detail-sheet.blade.php
     * action-sheet — fetched on demand when an influencer taps a result
     * card on the discovery page (same "single shared sheet, populated
     * via fetch" convention as components/campaign-edit-wizard.blade.php
     * on the brand side). Each offer now carries its own collaboration
     * type, payment, reach requirement, platforms, cover image, and
     * eligibility (see the Twenty-second-round rearchitecture in
     * CLAUDE.md) — the campaign-level fields this used to return
     * (collaboration_type/payment_type/etc.) don't exist anymore, since
     * different offers under one campaign can now genuinely differ.
     */
    public function show(Request $request, Campaign $campaign): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);
        abort_unless($campaign->status === 'active', 404);

        $campaign->load(['brandProfile.locations', 'niches.contentNiche']);

        $location = $campaign->brandProfile?->locations->first();

        // Only dates the influencer could actually still book — a past
        // visit window isn't a real option anymore, even though the
        // campaign itself is active. No separate application-deadline
        // check: the offer's own visit window is the implicit cutoff.
        $today = now()->toDateString();

        $offers = $campaign->offers()
            ->with('platforms')
            ->whereDate('visit_window_end', '>=', $today)
            ->orderBy('visit_window_start')
            ->get();

        $existingApplication = Application::where('influencer_profile_id', $profile->id)
            ->where('campaign_id', $campaign->id)
            ->first();

        $eligibilityInputs = $this->eligibilityService->inputsFor($profile);

        return response()->json([
            'id' => $campaign->id,
            'name' => $campaign->name,
            'description' => $campaign->description,
            'business_name' => $campaign->brandProfile?->business_name,
            'address' => $location?->formatted_address,
            'city' => $location?->city,
            'niches' => $campaign->niches->pluck('contentNiche.name')->filter()->values(),
            'already_applied' => $existingApplication !== null,
            'application_status' => $existingApplication?->status,
            'offers' => $offers->map(fn (Offer $offer) => [
                'id' => $offer->id,
                'date_label' => $this->dateLabel($offer),
                'slots' => $campaign->capacity_mode === 'offer' ? $offer->slots : null,
                'guests_allowed' => $offer->guests_allowed,
                'feature_image_url' => $offer->featureImageUrl(),
                'collaboration_type' => $offer->collaboration_type,
                'brand_brief' => $offer->brand_brief,
                'payment_type' => $offer->payment_type,
                'cash_amount' => $offer->cash_amount !== null ? (int) $offer->cash_amount : null,
                'cash_description' => $offer->cash_description,
                'comped_description' => $offer->comped_description,
                'min_followers' => $offer->min_followers,
                'platforms' => $offer->platforms->pluck('platform')->values(),
                'allow_ineligible_to_apply' => $offer->allow_ineligible_to_apply,
                'is_eligible' => $this->eligibilityService->isEligible($campaign, $offer, $eligibilityInputs),
            ])->values(),
        ]);
    }

    /**
     * The influencer's own "Offers" page — every application they've
     * made, with a status filter and a sort control. Plain query-string-
     * driven server rendering (`<a href="?status=...&sort=...">`), not
     * the discovery page's live-AJAX approach — there's no live-typing
     * search box or map to keep in sync here, just discrete filter/sort
     * choices on what's normally a short personal list, so a full page
     * reload per choice is simpler and costs nothing that matters.
     *
     * "Expired" is a DERIVED status, not a stored one: an application
     * still sitting at 'pending' once its offer's visit window has
     * passed is shown as Expired here without ever writing that back to
     * the database — there's no scheduled job/cron infrastructure in
     * this app to flip statuses over time, and computing it at read time
     * is simpler and always correct rather than needing to stay in sync
     * with a background process.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validStatuses = ['all', 'pending', 'accepted', 'rejected', 'expired'];
        $validSorts = ['newest', 'oldest', 'visit'];

        // Never hard-error on a mistyped/stale query string — a filter
        // page should just fall back to its defaults instead.
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $sort = $request->query('sort', 'newest');
        $sort = in_array($sort, $validSorts, true) ? $sort : 'newest';

        $applications = $profile->applications()
            ->with(['campaign.brandProfile', 'offer'])
            ->get()
            ->map(function (Application $application) {

                $displayStatus = $application->status;

                if (
                    $application->status === 'pending'
                    && $application->offer?->visit_window_end
                    && $application->offer->visit_window_end->isPast()
                ) {
                    $displayStatus = 'expired';
                }

                $application->display_status = $displayStatus;
                $application->status_label = ucfirst($displayStatus);
                $application->badge_class = match ($displayStatus) {
                    'accepted' => 'bg-green-dark',
                    'pending' => 'bg-yellow-dark',
                    'rejected' => 'bg-red-dark',
                    'expired' => 'bg-gray-dark',
                    default => 'bg-theme color-theme',
                };
                $application->date_label = $application->offer ? $this->dateLabel($application->offer) : '—';

                return $application;
            });

        if ($status !== 'all') {
            $applications = $applications->where('display_status', $status);
        }

        $applications = match ($sort) {
            'oldest' => $applications->sortBy('created_at'),
            'visit' => $applications->sortBy(fn (Application $application) => $application->offer?->visit_window_start),
            default => $applications->sortByDesc('created_at'),
        };

        return view('influencer.offers', [
            'applications' => $applications->values(),
            'status' => $status,
            'sort' => $sort,
        ]);
    }

    /**
     * "I'm Interested" -> optional message -> "Send Application". One
     * application per influencer per campaign (applications.unique on
     * influencer_profile_id+campaign_id) — picking a date/offer is part
     * of that single application, not a separate one per offer.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'offer_id' => ['required', 'integer', 'exists:offers,id'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $campaign = Campaign::with('niches')->findOrFail($validated['campaign_id']);

        abort_unless($campaign->status === 'active', 422);

        $offer = Offer::with('platforms')->findOrFail($validated['offer_id']);

        // Never trust a client-supplied offer_id blindly — it must
        // actually belong to the campaign being applied to.
        abort_unless($offer->campaign_id === $campaign->id, 422);

        if (Application::where('influencer_profile_id', $profile->id)->where('campaign_id', $campaign->id)->exists()) {
            return response()->json([
                'message' => 'You have already applied to this campaign.',
            ], 422);
        }

        $eligibilityInputs = $this->eligibilityService->inputsFor($profile);
        $isEligible = $this->eligibilityService->isEligible($campaign, $offer, $eligibilityInputs);

        if (!$isEligible && !$offer->allow_ineligible_to_apply) {
            return response()->json([
                'message' => 'You do not meet the eligibility requirements for this offer.',
            ], 403);
        }

        Application::create([
            'influencer_profile_id' => $profile->id,
            'campaign_id' => $campaign->id,
            'offer_id' => $offer->id,
            'message' => $validated['message'] ?? null,
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Your application has been sent!',
        ]);
    }

    private function dateLabel(Offer $offer): string
    {
        if (!$offer->visit_window_start || !$offer->visit_window_end) {
            return '—';
        }

        if ($offer->visit_window_start->equalTo($offer->visit_window_end)) {
            return $offer->visit_window_start->format('M j, Y');
        }

        return $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
    }
}
