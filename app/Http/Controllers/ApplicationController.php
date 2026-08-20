<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AppNotification;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\Visit;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        $campaign->load(['brandProfile.locations', 'brandProfile.user', 'niches.contentNiche']);

        $location = $campaign->brandProfile?->locations->first();

        // Only dates the influencer could actually still book — a past
        // visit window isn't a real option anymore, even though the
        // campaign itself is active. No separate application-deadline
        // check: the offer's own visit window is the implicit cutoff.
        $today = now()->toDateString();

        $offers = $campaign->offers()
            ->with(['platforms', 'locations.brandLocation'])
            ->whereDate('visit_window_end', '>=', $today)
            ->orderBy('visit_window_start')
            ->get();

        // campaign->setRelation so Offer::eligibleLocations() (called
        // below in 'all' mode) resolves against the SAME already-loaded
        // brandProfile.locations instead of firing its own query per
        // offer — $offer->campaign is otherwise a fresh lazy-load each
        // time since these Offers came from a `campaign->offers()`
        // query, not campaign->offers eager-loaded onto $campaign itself.
        $offers->each(fn (Offer $offer) => $offer->setRelation('campaign', $campaign));

        $existingApplication = Application::where('influencer_profile_id', $profile->id)
            ->where('campaign_id', $campaign->id)
            ->first();

        $eligibilityInputs = $this->eligibilityService->inputsFor($profile);

        return response()->json([
            'id' => $campaign->id,
            'name' => $campaign->name,
            'description' => $campaign->description,
            'brand_profile_id' => $campaign->brand_profile_id,
            'brand_username' => $campaign->brandProfile?->user?->username,
            'business_name' => $campaign->brandProfile?->business_name,
            'address' => $location?->formatted_address,
            'city' => $location?->city,
            'niches' => $campaign->niches->pluck('contentNiche.name')->filter()->values(),
            'already_applied' => $existingApplication !== null,
            'application_status' => $existingApplication?->status,
            'offers' => $offers->map(fn (Offer $offer) => [
                'id' => $offer->id,
                'date_label' => $this->dateLabel($offer),
                'is_specific_date' => $offer->isSpecificDate(),
                'visit_window_start' => $offer->visit_window_start?->format('Y-m-d'),
                'visit_window_end' => $offer->visit_window_end?->format('Y-m-d'),
                'slots' => $campaign->capacity_mode === 'offer' ? $offer->slots : null,
                // effectiveRemainingSlots() already resolves per-offer vs.
                // pooled-across-campaign capacity depending on
                // capacity_mode — null means unlimited, 0 means full.
                'spots_left' => $offer->effectiveRemainingSlots(),
                'is_full' => $offer->isFull(),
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
                'locations' => $offer->eligibleLocations()->map(fn ($loc) => [
                    'id' => $loc->id,
                    'label' => $loc->displayLabel(),
                ])->values(),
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

        $validStatuses = ['all', 'pending', 'accepted', 'proposed', 'scheduled', 'completed', 'rejected', 'expired'];
        $validSorts = ['newest', 'oldest', 'visit'];

        // Never hard-error on a mistyped/stale query string — a filter
        // page should just fall back to its defaults instead.
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $sort = $request->query('sort', 'newest');
        $sort = in_array($sort, $validSorts, true) ? $sort : 'newest';

        $applications = $profile->applications()
            ->with(['campaign.brandProfile', 'offer', 'visit'])
            ->get()
            ->map(fn (Application $application) => $this->decorateApplication($application));

        if ($status !== 'all') {
            $applications = $applications->where('display_status', $status);
        }

        $applications = match ($sort) {
            'oldest' => $applications->sortBy('created_at'),
            'visit' => $applications->sortBy(fn (Application $application) => $application->visit?->scheduled_date ?? $application->offer?->visit_window_start),
            default => $applications->sortByDesc('created_at'),
        };

        $applications = $applications->values();

        // The Status/Sort controls on this page fetch this same route via
        // XHR to refresh just the results list, not a full Turbo
        // navigation — see influencer/offers.blade.php's own script for
        // why (a full navigation faded the whole page including the
        // filter controls themselves for what's really just a content
        // update). Returning the results-only partial for that request
        // keeps the full-page view and the AJAX refresh backed by the
        // exact same markup/query logic, with no separate JSON shape to
        // keep in sync.
        if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('influencer.offers-list', [
                'applications' => $applications,
                'status' => $status,
            ]);
        }

        // "Upcoming Visits" — the first block on the full page, below the
        // filter/sort controls, independent of whatever Status/Sort is
        // currently selected for the list below it (so it doesn't
        // disappear/reorder as the influencer plays with those filters).
        // Only status === 'scheduled' visits — a still-'proposed' one
        // isn't a real commitment yet, so it stays out of this block,
        // reachable only via the normal filtered list/detail sheet.
        $upcomingVisits = Visit::query()
            ->whereHas('application', fn ($query) => $query->where('influencer_profile_id', $profile->id))
            ->where('status', 'scheduled')
            ->with('application.campaign.brandProfile')
            ->orderBy('scheduled_date')
            ->get();

        return view('influencer.offers', [
            'applications' => $applications,
            'status' => $status,
            'sort' => $sort,
            'upcomingVisits' => $upcomingVisits,
            'similarOffers' => $this->similarOffersFor($profile),
        ]);
    }

    /**
     * Re-engagement — a decline/expiry used to just be a dead end even
     * when other eligible offers exist. Only computed (and only shown)
     * when there's an actual recent trigger, so a normal, no-news visit
     * to this page doesn't get a permanent widget nobody asked for.
     * "Cancelled" isn't checked here — ApplicationController::cancel()
     * hard-deletes the row, so there's nothing left to query for that
     * case; only "declined" (rejected) and "expired" (still-pending,
     * window passed) leave a real row behind.
     */
    private function similarOffersFor(InfluencerProfile $profile): Collection
    {
        $since = now()->subDays(7);
        $today = now()->toDateString();

        $hasRecentSetback = $profile->applications()
            ->where(function ($query) use ($since, $today) {
                $query->where(function ($inner) use ($since) {
                    $inner->where('status', 'rejected')->where('updated_at', '>=', $since);
                })->orWhere(function ($inner) use ($since, $today) {
                    $inner->where('status', 'pending')
                        ->whereHas('offer', fn ($q) => $q->whereDate('visit_window_end', '>=', $since->toDateString())
                            ->whereDate('visit_window_end', '<', $today));
                });
            })
            ->exists();

        if (! $hasRecentSetback) {
            return collect();
        }

        $appliedCampaignIds = $profile->applications()->pluck('campaign_id');
        $inputs = $this->eligibilityService->inputsFor($profile);

        // Small cap on how many active campaigns get scanned for
        // eligibility before giving up — this is a nice-to-have widget,
        // not worth an unbounded table scan on a large campaign table.
        $candidates = Campaign::query()
            ->where('status', 'active')
            ->whereNotIn('id', $appliedCampaignIds)
            ->whereHas('offers', fn ($query) => $query->whereDate('visit_window_end', '>=', $today))
            ->with(['brandProfile', 'niches', 'offers.platforms'])
            ->latest()
            ->limit(20)
            ->get();

        return $candidates
            ->filter(function (Campaign $campaign) use ($inputs, $today) {
                $bookableOffers = $campaign->offers->filter(
                    fn (Offer $offer) => $offer->visit_window_end && $offer->visit_window_end->toDateString() >= $today
                );

                $bookableOffers->each(fn (Offer $offer) => $offer->setRelation('campaign', $campaign));

                return $bookableOffers->contains(
                    fn (Offer $offer) => $this->eligibilityService->isEligible($campaign, $offer, $inputs)
                        && $offer->effectiveRemainingSlots() !== 0
                );
            })
            ->take(3)
            ->values();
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
            'offer_location_id' => ['nullable', 'integer', 'exists:brand_locations,id'],
            'proposed_visit_date' => ['nullable', 'date'],
        ]);

        $campaign = Campaign::with(['niches', 'brandProfile.locations'])->findOrFail($validated['campaign_id']);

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

        // Resolved server-side, never trusting the client's choice
        // outright: a single-location offer always resolves to that one
        // location regardless of what (if anything) was submitted; a
        // multi-location offer requires the submitted id to actually be
        // one of ITS eligible locations.
        $offer->setRelation('campaign', $campaign);
        $eligibleLocations = $offer->eligibleLocations();

        if ($eligibleLocations->count() === 1) {
            $offerLocationId = $eligibleLocations->first()->id;
        } elseif ($eligibleLocations->count() > 1) {
            if (!($validated['offer_location_id'] ?? null) || !$eligibleLocations->contains('id', $validated['offer_location_id'])) {
                return response()->json([
                    'message' => 'Please choose which location you\'d like to visit.',
                ], 422);
            }

            $offerLocationId = $validated['offer_location_id'];
        } else {
            return response()->json([
                'message' => 'This offer is not currently available at any location.',
            ], 422);
        }

        // Resolved server-side like offer_location_id above, not via a
        // declarative rule — the valid bound is offer-dependent. A
        // specific-date offer has nothing to pick (the date IS the
        // offer), so any client-submitted value is ignored outright; a
        // range offer requires a pick, inclusive of both window ends.
        if ($offer->isSpecificDate()) {
            $proposedVisitDate = null;
        } else {
            $submittedDate = $validated['proposed_visit_date'] ?? null;

            if (! $submittedDate) {
                return response()->json([
                    'message' => 'Please choose your preferred visit date.',
                ], 422);
            }

            $parsedDate = \Illuminate\Support\Carbon::parse($submittedDate)->startOfDay();

            if (
                $parsedDate->lt($offer->visit_window_start->copy()->startOfDay())
                || $parsedDate->gt($offer->visit_window_end->copy()->startOfDay())
            ) {
                return response()->json([
                    'message' => 'Please choose a date within the offer\'s available window.',
                ], 422);
            }

            $proposedVisitDate = $parsedDate->toDateString();
        }

        $application = Application::create([
            'influencer_profile_id' => $profile->id,
            'campaign_id' => $campaign->id,
            'offer_id' => $offer->id,
            'offer_location_id' => $offerLocationId,
            'proposed_visit_date' => $proposedVisitDate,
            'status' => 'pending',
        ]);

        if ($campaign->brandProfile?->user) {
            AppNotification::send(
                recipient: $campaign->brandProfile->user,
                type: 'application_received',
                title: $profile->known_as ?: $user->name,
                body: 'Applied to '.($offer->displayName()),
                url: route('brand.applications.index', absolute: false),
                imageUrl: $profile->profileImageUrl()
            );
        }

        // Conversation now created immediately, not deferred until the
        // brand accepts/chats — explicit request: the applicant is
        // navigated straight to it and can send exactly one opening
        // message (replacing the old free-text "personal message" field
        // this endpoint used to accept and store on the Application row
        // itself); Conversation::canUserSendMessage() enforces the
        // "one message, then locked until a decision" rule from there.
        $application->setRelation('campaign', $campaign);
        $conversation = Conversation::findOrCreateForApplication($application);

        return response()->json([
            'success' => true,
            'message' => 'Your application has been sent!',
            'conversation_url' => route('chats.show', $conversation->id),
        ]);
    }

    /**
     * The applicant's own view of a single application — campaign +
     * offer details plus which action buttons apply, opened by tapping a
     * row on the Offers page (offer-detail-sheet.blade.php). Cancel is
     * offered for the underlying DB status, not the derived
     * display_status — an "Expired" row is still really `pending`
     * underneath, so it gets the same Cancel option a normal pending
     * application does. can_chat now reflects whether a conversation
     * actually exists (post-accept, or the influencer already chose Chat
     * on a proactive offer) rather than a raw status check.
     */
    public function applicationDetail(Request $request, Application $application): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);
        abort_unless($application->influencer_profile_id === $profile->id, 403);

        $application->load(['campaign.brandProfile.user', 'offer', 'offerLocation', 'visit', 'conversation']);

        $this->decorateApplication($application);

        $offer = $application->offer;

        return response()->json([
            'id' => $application->id,
            'status' => $application->status,
            'display_status' => $application->display_status,
            'status_label' => $application->status_label,
            'badge_class' => $application->badge_class,
            'campaign_name' => $application->campaign->name,
            'campaign_description' => $application->campaign->description,
            'feature_image_url' => $application->campaign->featureImageUrl(),
            'business_name' => $application->campaign->brandProfile?->business_name,
            'brand_username' => $application->campaign->brandProfile?->user?->username,
            // The OTHER party's trust signal, shown at the exact moment
            // this influencer is deciding whether to work with them — see
            // InfluencerProfile::reputationBadge()'s own docblock for the
            // design reasoning (null below a minimum sample size, not
            // just a low score).
            'brand_reputation_badge' => $application->campaign->brandProfile?->reputationBadge(),
            'location_label' => $application->offerLocation?->displayLabel(),
            'location_address' => $application->offerLocation?->formatted_address,
            'date_label' => $application->date_label,
            'collaboration_type' => $offer?->collaboration_type,
            'payment_type' => $offer?->payment_type,
            'cash_amount' => $offer?->cash_amount !== null ? (int) $offer->cash_amount : null,
            'cash_description' => $offer?->cash_description,
            'comped_description' => $offer?->comped_description,
            'guests_allowed' => $offer?->guests_allowed,
            'message' => $application->message,
            'initiated_by' => $application->initiated_by,
            // A brand-initiated offer still sitting at 'pending' gets its
            // own Accept/Decline (see updateStatus() below) instead of the
            // plain Cancel a self-applied application gets — there's
            // nothing for the influencer to "accept" on their own
            // application, that's the brand's decision to make.
            'can_accept_or_decline' => $application->initiated_by === 'brand' && $application->status === 'pending',
            // Once a Visit exists (proposed/scheduled/completed), this
            // blunt hard-delete cancel is retired in favor of
            // VisitController::cancel() — that path preserves the Visit
            // row (and any completion/rating history) rather than
            // destroying it via cascade, and correctly rejects the
            // application instead of just removing it outright.
            'can_cancel' => $application->status === 'pending' || ($application->status === 'accepted' && ! $application->visit),
            'can_chat' => $application->conversation !== null,
            'conversation_url' => $application->conversation ? route('chats.show', $application->conversation->id) : null,
            'visit_id' => $application->visit?->id,
            'visit_status' => $application->visit?->status,
        ]);
    }

    /**
     * Influencer's own Accept/Decline/Chat for a brand-initiated
     * proactive offer — the influencer-side mirror of
     * BrandApplicationController::updateStatus(), restricted to exactly
     * that one case (initiated_by === 'brand', still pending): a
     * self-applied application has nothing for the influencer to
     * "accept" here (that's the brand's own call), and an already-decided
     * one can't be re-decided. Chat and Accept both find-or-create the
     * conversation and unlock messaging identically (Conversation::
     * canUserSendMessage()) — Chat alone does NOT change the
     * application's status, it's an explicit "let's talk before
     * deciding" option available alongside Accept/Decline.
     */
    public function updateStatus(Request $request, Application $application): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);
        abort_unless($application->influencer_profile_id === $profile->id, 403);
        abort_unless($application->initiated_by === 'brand' && $application->status === 'pending', 422);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:accepted,rejected,chat'],
        ]);

        $application->loadMissing('campaign.brandProfile.user', 'offer');

        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
        $brandUser = $application->campaign->brandProfile?->user;
        $influencerTitle = $profile->known_as ?: $user->name;
        $influencerImage = $profile->profileImageUrl();

        if ($validated['status'] === 'chat') {
            $conversation = Conversation::findOrCreateForApplication($application);

            // Was gated on wasRecentlyCreated before conversations
            // existed from apply time onward — the conversation is now
            // never "recently created" by the time anyone reaches this
            // action, so the real signal is "has a decision been made
            // yet at all", not "did this row just get inserted".
            if ($conversation->latestEventType() === null) {
                $conversation->logEvent('chat_opened', $subtitle, $user->id);

                if ($brandUser) {
                    AppNotification::send(
                        recipient: $brandUser,
                        type: 'chat_opened',
                        title: $influencerTitle,
                        body: 'Started chatting about '.$subtitle,
                        url: route('chats.show', $conversation->id, absolute: false),
                        imageUrl: $influencerImage
                    );
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Chat opened.',
                'conversation_url' => route('chats.show', $conversation->id),
            ]);
        }

        if ($validated['status'] === 'accepted') {
            // Real capacity enforcement — slots were purely decorative
            // before (nothing anywhere counted accepted applications
            // against them). effectiveRemainingSlots() resolves the right
            // capacity source for this offer's campaign's capacity_mode
            // (per-offer vs. pooled-across-campaign) so this doesn't have
            // to branch on that itself.
            abort_if(
                $application->offer?->effectiveRemainingSlots() === 0,
                422,
                'This offer has no open slots left.'
            );
        }

        $application->update(['status' => $validated['status']]);

        if ($validated['status'] === 'accepted') {
            // findOrCreateForApplication() resolves the existing
            // conversation if the influencer already chose Chat first,
            // or creates a fresh one — either way, acceptance itself is
            // always logged as its own event.
            $conversation = Conversation::findOrCreateForApplication($application);
            $conversation->logEvent('offer_accepted', $subtitle, $user->id);

            Visit::autoScheduleIfDateKnown($application, $user->id);

            if ($brandUser) {
                AppNotification::send(
                    recipient: $brandUser,
                    type: 'offer_accepted',
                    title: $influencerTitle,
                    body: 'Accepted your offer: '.$subtitle,
                    url: route('chats.show', $conversation->id, absolute: false),
                    imageUrl: $influencerImage
                );
            }
        } else {
            // Never manufactures a conversation for a plain decline — one
            // only exists here if the influencer already chose Chat first.
            $conversation = Conversation::where('application_id', $application->id)->first();

            if ($conversation) {
                $conversation->logEvent('offer_declined', $subtitle, $user->id);
            }

            if ($brandUser) {
                AppNotification::send(
                    recipient: $brandUser,
                    type: 'offer_declined',
                    title: $influencerTitle,
                    body: 'Declined your offer: '.$subtitle,
                    url: $conversation ? route('chats.show', $conversation->id, absolute: false) : route('brand.applications.index', absolute: false),
                    imageUrl: $influencerImage
                );
            }
        }

        $conversationUrl = $validated['status'] === 'accepted' && $conversation
            ? route('chats.show', $conversation->id)
            : null;

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'accepted' ? 'Offer accepted!' : 'Offer declined.',
            'conversation_url' => $conversationUrl,
        ]);
    }

    /**
     * Withdraw an application — available while it's still pending
     * (including one that's gone "Expired") or after it's been accepted
     * but ONLY before any Visit has been proposed (once one exists, use
     * VisitController::cancel() instead — see applicationDetail()'s own
     * can_cancel comment for why: that path preserves the Visit's history
     * instead of destroying it via cascade). A plain delete rather than a
     * "cancelled" status: removing the row also frees the influencer to
     * apply to the same campaign again later, which is the behavior a
     * "cancel" action implies here (this app's one-application-per-
     * campaign unique constraint would otherwise block a second attempt
     * forever).
     */
    public function cancel(Request $request, Application $application): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);
        abort_unless($application->influencer_profile_id === $profile->id, 403);

        $application->loadMissing('visit');

        $canCancel = $application->status === 'pending'
            || ($application->status === 'accepted' && ! $application->visit);

        abort_unless($canCancel, 422);

        $application->loadMissing('campaign.brandProfile.user', 'offer', 'conversation');

        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;

        // A conversation only exists here if the receiving party already
        // accepted or chose Chat — a plain pending application with
        // neither never has one. logEvent() before delete() so the
        // 'offer_cancelled' card (and the conversation itself, preserved
        // via nullOnDelete() on application_id) survives the hard-delete
        // below.
        if ($application->conversation) {
            $application->conversation->logEvent('offer_cancelled', $subtitle, $user->id);
        }

        // Unlike the event card above, this fires regardless of whether
        // a conversation ever existed — the brand should still learn a
        // still-pending, never-chatted application was withdrawn, not
        // just one that reached chat/accept first.
        if ($application->campaign->brandProfile?->user) {
            AppNotification::send(
                recipient: $application->campaign->brandProfile->user,
                type: 'offer_cancelled',
                title: $profile->known_as ?: $user->name,
                // Neutral wording — this fires whether the influencer is
                // withdrawing their OWN self-application or declining-by-
                // cancelling a brand's still-pending proactive offer (this
                // method doesn't distinguish the two directions, same as
                // the 'offer_cancelled' event type it logs above).
                body: 'Cancelled: '.$subtitle,
                url: $application->conversation
                    ? route('chats.show', $application->conversation->id, absolute: false)
                    : route('brand.applications.index', absolute: false),
                imageUrl: $profile->profileImageUrl()
            );
        }

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Application cancelled.',
        ]);
    }

    private function decorateApplication(Application $application): Application
    {
        $displayStatus = $application->status;

        // Date-string comparison, not ->isPast() — see Application::
        // isCompleted()'s own comment for why: ->isPast() on a date-only
        // field flags "today" as already past from midnight onward,
        // expiring an offer hours before the day it's still valid for
        // actually ends.
        if (
            $application->status === 'pending'
            && $application->offer?->visit_window_end
            && $application->offer->visit_window_end->toDateString() < now()->toDateString()
        ) {
            $displayStatus = 'expired';
        }

        // 'proposed'/'scheduled'/'completed' once accepted and a Visit
        // exists — matches Visit::$status directly, and
        // BrandApplicationController::displayStatus()'s identical
        // derivation on the other side, so both parties see the same
        // vocabulary for the same collaboration.
        if ($application->status === 'accepted' && $application->visit) {
            $displayStatus = $application->visit->status;
        }

        $application->display_status = $displayStatus;
        $application->status_label = ucfirst($displayStatus);
        $application->badge_class = match ($displayStatus) {
            'accepted' => 'bg-green-dark',
            'pending' => 'bg-yellow-dark',
            'rejected' => 'bg-red-dark',
            'expired' => 'bg-gray-dark',
            'proposed' => 'bg-blue-dark',
            'scheduled' => 'bg-teal-dark',
            'completed' => 'bg-green-dark',
            default => 'bg-theme color-theme',
        };
        $application->date_label = $application->visit?->scheduled_date?->format('M j, Y')
            ?? $application->proposed_visit_date?->format('M j, Y')
            ?? ($application->offer ? $this->dateLabel($application->offer) : '—');

        return $application;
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
