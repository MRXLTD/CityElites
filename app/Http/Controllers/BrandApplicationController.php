<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Conversation;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Brand-side application review — the "Applications" bottom-nav tab.
 * Symmetric to ApplicationController, which handles the influencer's own
 * side of applying/viewing applications; this one is the brand's side of
 * seeing who applied and accepting/rejecting them, kept in its own
 * controller rather than added to ApplicationController since the two
 * are quite different concerns even though they touch the same table
 * (mirrors how CampaignController/OfferController are brand-only while
 * ApplicationController stayed influencer-only).
 */
class BrandApplicationController extends Controller
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibilityService
    ) {}

    /**
     * Every application across every one of this brand's campaigns, in
     * one flat list — theme-source/page-tasks-dash.html's "Assigned to
     * You" card pattern, one row per application, with a Status/Sort By
     * filter card mirroring the influencer's own Offers page
     * (ApplicationController::index()) exactly — same plain query-string-
     * driven server rendering (no AJAX), same reasoning for why that's
     * the right call here. display_status is DERIVED at read time, same
     * "no scheduled job to keep a stored status in sync" precedent: an
     * accepted application splits into "confirmed" (visit still ahead)
     * vs. "completed" (visit date already passed) without ever writing
     * either back to the database — there's no QR-scan completion flow
     * built yet (see CLAUDE.md's "Not started yet"), so "completed" here
     * is a best-effort inference from the date, not a real scan
     * confirmation. Deliberately "Completed", not "Expired" (the
     * influencer Offers page's fourth status) — the two aren't the same
     * concept: the influencer's "Expired" is a still-PENDING application
     * whose window passed with nothing decided, which has no brand-side
     * equivalent worth a separate filter for (a brand simply never acted
     * on it, still shows under Pending here); "Completed" is an ACCEPTED
     * application whose collaboration has actually happened.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $brandProfile = $user->brandProfile;

        abort_unless($brandProfile, 404);

        $validStatuses = ['all', 'pending', 'confirmed', 'completed', 'rejected'];
        $validSorts = ['newest', 'oldest', 'visit'];
        // "Applications" (influencer-initiated, the default/primary view)
        // vs. "My Offers" (this brand's own proactive invites) — split
        // out for structure, since the two used to render mixed together
        // in one flat list with no way to tell them apart at a glance.
        $validTypes = ['applications', 'offers', 'all'];

        // Never hard-error on a mistyped/stale query string — same
        // fallback-to-defaults behavior as the influencer Offers page.
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $sort = $request->query('sort', 'newest');
        $sort = in_array($sort, $validSorts, true) ? $sort : 'newest';

        $type = $request->query('type', 'applications');
        $type = in_array($type, $validTypes, true) ? $type : 'applications';

        $applications = Application::query()
            ->whereHas('campaign', fn ($query) => $query->where('brand_profile_id', $brandProfile->id))
            ->with(['influencerProfile.user', 'campaign', 'offer', 'offerLocation'])
            ->get()
            ->map(function (Application $application) {
                $application->display_status = $this->displayStatus($application);

                return $application;
            });

        if ($type === 'applications') {
            $applications = $applications->where('initiated_by', 'influencer');
        } elseif ($type === 'offers') {
            $applications = $applications->where('initiated_by', 'brand');
        }

        if ($status !== 'all') {
            $applications = $applications->where('display_status', $status);
        }

        $applications = match ($sort) {
            'oldest' => $applications->sortBy('created_at'),
            'visit' => $applications->sortBy(fn (Application $application) => $application->offer?->visit_window_start),
            default => $applications->sortByDesc('created_at'),
        };

        $applications = $applications->values();

        // Same XHR-refresh convention as ApplicationController::index()
        // (the influencer-side Offers page) — see that method's own
        // comment for why.
        if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('brand.applications.list', [
                'applications' => $applications,
                'status' => $status,
                'type' => $type,
            ]);
        }

        return view('brand.applications.index', [
            'applications' => $applications,
            'status' => $status,
            'sort' => $sort,
            'type' => $type,
        ]);
    }

    /**
     * Applicant summary for the shared application-detail-sheet.blade.php
     * — fetched on demand when a brand taps an application row, same
     * "single shared sheet, populated via fetch" convention as every
     * other detail sheet in this app. Reuses CampaignEligibilityService::
     * inputsFor() for niches/reach rather than re-deriving them, since
     * that's the exact same aggregate (max follower count across the
     * influencer's own social rows) already computed there.
     */
    public function show(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $application->load(['influencerProfile.user', 'influencerProfile.locations.location', 'campaign', 'offer', 'offerLocation']);

        $profile = $application->influencerProfile;
        $inputs = $this->eligibilityService->inputsFor($profile);

        $niches = $profile->niches()
            ->with('contentNiche')
            ->get()
            ->pluck('contentNiche.name')
            ->filter()
            ->values();

        $cities = $profile->locations
            ->pluck('location.name')
            ->filter()
            ->values();

        return response()->json([
            'id' => $application->id,
            'status' => $application->status,
            'display_status' => $this->displayStatus($application),
            'influencer_profile_id' => $profile->id,
            'influencer_username' => $profile->user->username,
            'influencer_name' => $profile->user->name,
            'initiated_by' => $application->initiated_by,
            'cities' => $cities,
            'niches' => $niches,
            'reach' => $inputs['followers'],
            'message' => $application->message,
            'campaign_name' => $application->campaign->name,
            'location_label' => $application->offerLocation?->displayLabel(),
            'location_address' => $application->offerLocation?->formatted_address,
            'date_label' => $this->dateLabel($application->offer),
            // Only true once, ever — see recommend() below for why this
            // isn't just "recommended === null".
            'can_recommend' => $this->displayStatus($application) === 'completed' && $application->recommended === null,
            'recommended' => $application->recommended,
        ]);
    }

    /**
     * Accept/decline — a single status field update, always available
     * regardless of the application's current status (lets a brand
     * change their mind either direction), matching this app's existing
     * "one shared PATCH, simple validation" convention (e.g.
     * OfferController::update()) rather than separate accept()/decline()
     * endpoints for what's really the same one-field write. Accepting
     * ALSO finds-or-creates the conversation between this brand and the
     * influencer and returns its URL, so the sheet's own JS can jump
     * straight into a chat with them — explicit request ("the Accept
     * button accepts the application and goes directly to a
     * conversation with the influencer").
     */
    public function updateStatus(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:accepted,rejected'],
        ]);

        // A brand can decline/withdraw its own proactive offer (handled
        // below via the $isOwnProactiveOffer branch, logged as
        // "cancelled" rather than "declined") but can never ACCEPT one —
        // that decision belongs to the invited influencer alone
        // (ApplicationController::updateStatus() is their side of this
        // same endpoint pair). Previously unchecked here, which let a
        // brand accept its own offer through this same "brand reviews an
        // application" flow.
        abort_if(
            $validated['status'] === 'accepted' && $application->initiated_by === 'brand',
            403,
            'Only the invited influencer can accept this offer.'
        );

        $application->update(['status' => $validated['status']]);

        $application->loadMissing('influencerProfile.user', 'campaign.brandProfile', 'offer');

        $subtitle = $application->offer ? "{$application->campaign->name} · {$this->dateLabel($application->offer)}" : $application->campaign->name;
        $conversationUrl = null;

        if ($validated['status'] === 'accepted') {
            $conversation = Conversation::findOrCreateFor(
                $application->campaign->brand_profile_id,
                $application->influencer_profile_id
            );

            $conversation->logEvent('offer_accepted', $subtitle, $request->user()->id);

            $conversationUrl = route('chats.show', $application->influencerProfile->user->username);
        } else {
            // Both ApplicationController::store() and
            // InfluencerProfileController::invite() now create the
            // conversation immediately, so this always finds one in
            // practice — the null-guard stays purely as defensive
            // insurance. Declining the brand's OWN previously-sent
            // proactive offer (initiated_by === 'brand') isn't really
            // "declining", it's withdrawing an offer the brand itself
            // made, hence "cancelled" rather than "declined" in the
            // resulting card.
            $conversation = Conversation::where('brand_profile_id', $application->campaign->brand_profile_id)
                ->where('influencer_profile_id', $application->influencer_profile_id)
                ->first();

            if ($conversation) {
                $isOwnProactiveOffer = $application->initiated_by === 'brand';

                $conversation->logEvent(
                    $isOwnProactiveOffer ? 'offer_cancelled' : 'offer_declined',
                    $subtitle,
                    $request->user()->id
                );
            }
        }

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'accepted' ? 'Application accepted.' : 'Application declined.',
            'conversation_url' => $conversationUrl,
        ]);
    }

    /**
     * A brand's one-time "recommend this influencer?" call, only ever
     * offered once an application's own display_status derives as
     * "completed" (see displayStatus() below) — locked once set (never
     * "already decided, allow re-deciding") so the resulting
     * collaboration score can't be gamed by re-voting; recommended
     * starts null specifically so "never decided" and "decided not to
     * recommend" (false) stay distinguishable in
     * InfluencerProfile::collaborationScorePercent().
     */
    public function recommend(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        abort_unless($this->displayStatus($application) === 'completed', 422);
        abort_unless($application->recommended === null, 422);

        $validated = $request->validate([
            'recommended' => ['required', 'boolean'],
        ]);

        $application->update([
            'recommended' => $validated['recommended'],
            'recommended_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $validated['recommended'] ? 'Thanks for recommending this influencer!' : 'Feedback recorded.',
        ]);
    }

    private function authorizeApplication(Request $request, Application $application): void
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $application->loadMissing('campaign');

        abort_unless($application->campaign->brand_profile_id === $user->brandProfile?->id, 403);
    }

    private function displayStatus(Application $application): string
    {
        if ($application->status === 'rejected') {
            return 'rejected';
        }

        if ($application->status === 'accepted') {
            return $application->isCompleted() ? 'completed' : 'confirmed';
        }

        return 'pending';
    }

    private function dateLabel(?Offer $offer): string
    {
        if (!$offer || !$offer->visit_window_start || !$offer->visit_window_end) {
            return '—';
        }

        if ($offer->visit_window_start->equalTo($offer->visit_window_end)) {
            return $offer->visit_window_start->format('M j, Y');
        }

        return $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
    }
}
