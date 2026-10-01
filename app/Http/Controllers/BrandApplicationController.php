<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\Offer;
use App\Models\Visit;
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

        $validStatuses = ['all', 'pending', 'accepted', 'proposed', 'scheduled', 'completed', 'rejected'];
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
            ->with(['influencerProfile.user', 'campaign', 'offer', 'offerLocation', 'visit'])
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
            'visit' => $applications->sortBy(fn (Application $application) => $application->visit?->scheduled_date ?? $application->offer?->visit_window_start),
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

        $application->load(['influencerProfile.user', 'influencerProfile.locations.location', 'campaign', 'offer', 'offerLocation', 'visit', 'conversation']);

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
            // The OTHER party's trust signal, shown at the exact moment
            // this brand is deciding whether to accept — see
            // InfluencerProfile::reputationBadge()'s own docblock.
            'influencer_reputation_badge' => $profile->reputationBadge(),
            'initiated_by' => $application->initiated_by,
            'cities' => $cities,
            'niches' => $niches,
            'reach' => $inputs['followers'],
            'message' => $application->message,
            'campaign_name' => $application->campaign->name,
            'location_label' => $application->offerLocation?->displayLabel(),
            'location_address' => $application->offerLocation?->formatted_address,
            'date_label' => $application->visit?->scheduled_date?->format('M j, Y')
                ?? $application->proposed_visit_date?->format('M j, Y')
                ?? ($application->offer?->dateLabel() ?? '—'),
            // The sheet uses these two to decide which visit-status block
            // to render (Propose / Awaiting response / Scheduled+Complete /
            // Completed+Rate) — deeper visit detail (dates, QR/PIN, ratings)
            // comes from VisitController::show() once it knows the id,
            // same "summary here, full detail via its own fetch" split as
            // every other nested concept in this app's sheets.
            'visit_id' => $application->visit?->id,
            'visit_status' => $application->visit?->status,
            'conversation_url' => $application->conversation ? route('chats.show', $application->conversation->id) : null,
        ]);
    }

    /**
     * Accept/Decline/Chat. Accept/decline is a single status field update,
     * always available regardless of the application's current status
     * (lets a brand change their mind either direction), matching this
     * app's existing "one shared PATCH, simple validation" convention
     * (e.g. OfferController::update()) rather than separate endpoints for
     * what's really the same one-field write. Chat finds-or-creates the
     * conversation and unlocks messaging identically to Accept — it does
     * NOT change the application's status, it's an explicit "let's talk
     * before deciding" option available alongside Accept/Decline.
     */
    public function updateStatus(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:accepted,rejected,chat'],
        ]);

        // A brand can decline/withdraw its own proactive offer (handled
        // below via the $isOwnProactiveOffer branch, logged as
        // "cancelled" rather than "declined") but can never ACCEPT or
        // CHAT on one — that decision belongs to the invited influencer
        // alone (ApplicationController::updateStatus() is their side of
        // this same endpoint pair). A brand is never the "receiver" of
        // its own proactive offer.
        abort_if(
            in_array($validated['status'], ['accepted', 'chat'], true) && $application->initiated_by === 'brand',
            403,
            'Only the invited influencer can accept or chat about this offer.'
        );

        $application->loadMissing('influencerProfile.user', 'campaign.brandProfile', 'offer');

        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
        $influencerUser = $application->influencerProfile?->user;
        $brandProfile = $application->campaign->brandProfile;
        $brandTitle = $brandProfile?->business_name ?? 'A brand';
        $brandImage = $brandProfile?->profileImageUrl();

        if ($validated['status'] === 'chat') {
            $conversation = Conversation::findOrCreateForApplication($application);

            // Was gated on wasRecentlyCreated before conversations
            // existed from apply time onward — see ApplicationController::
            // updateStatus()'s identical comment for why that guard no
            // longer means anything by the time this action runs.
            if ($conversation->latestEventType() === null) {
                $conversation->logEvent('chat_opened', $subtitle, $request->user()->id);

                if ($influencerUser) {
                    AppNotification::send(
                        recipient: $influencerUser,
                        type: 'chat_opened',
                        title: $brandTitle,
                        body: 'Started chatting about '.$subtitle,
                        url: route('chats.show', $conversation->id, absolute: false),
                        imageUrl: $brandImage
                    );
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Chat opened.',
                'conversation_url' => route('chats.show', $conversation->id),
            ]);
        }

        // Once a Visit has been proposed/scheduled/completed, this blunt
        // status flip is retired in favor of VisitController::cancel() —
        // that path keeps the Application and Visit statuses in sync
        // (rejecting the application AND marking the visit cancelled
        // together) instead of silently leaving a scheduled/completed
        // Visit pointing at a now-rejected Application.
        abort_if(
            $application->loadMissing('visit')->visit !== null,
            422,
            'This application already has a visit in progress — cancel the visit instead.'
        );

        if ($validated['status'] === 'accepted') {
            abort_if(
                $application->isExpired(),
                422,
                'This offer\'s visit window has already ended.'
            );
            // Real capacity enforcement — see ApplicationController::
            // updateStatus()'s identical check for why effectiveRemainingSlots()
            // is the right method to call here rather than branching on
            // capacity_mode directly.
            abort_if(
                $application->offer?->effectiveRemainingSlots() === 0,
                422,
                'This offer has no open slots left.'
            );
        }

        $application->update(['status' => $validated['status']]);

        $conversationUrl = null;

        if ($validated['status'] === 'accepted') {
            // Resolves the existing conversation if the influencer
            // already chose Chat first, or creates a fresh one — either
            // way, acceptance itself is always logged as its own event.
            $conversation = Conversation::findOrCreateForApplication($application);

            $conversation->logEvent('offer_accepted', $subtitle, $request->user()->id);

            Visit::autoScheduleIfDateKnown($application, $request->user()->id);

            $conversationUrl = route('chats.show', $conversation->id);

            if ($influencerUser) {
                AppNotification::send(
                    recipient: $influencerUser,
                    type: 'offer_accepted',
                    title: $brandTitle,
                    body: 'Accepted your application: '.$subtitle,
                    url: $conversationUrl ? route('chats.show', $conversation->id, absolute: false) : null,
                    imageUrl: $brandImage
                );
            }
        } else {
            // Never manufactures a conversation for a plain decline — one
            // only exists here if the influencer already chose Chat
            // first. Declining the brand's OWN previously-sent proactive
            // offer (initiated_by === 'brand') isn't really "declining",
            // it's withdrawing an offer the brand itself made, hence
            // "cancelled" rather than "declined" in the resulting card.
            $conversation = Conversation::where('application_id', $application->id)->first();
            $isOwnProactiveOffer = $application->initiated_by === 'brand';

            if ($conversation) {
                $conversation->logEvent(
                    $isOwnProactiveOffer ? 'offer_cancelled' : 'offer_declined',
                    $subtitle,
                    $request->user()->id
                );
            }

            if ($influencerUser) {
                AppNotification::send(
                    recipient: $influencerUser,
                    type: $isOwnProactiveOffer ? 'offer_cancelled' : 'offer_declined',
                    title: $brandTitle,
                    body: ($isOwnProactiveOffer ? 'Cancelled their offer: ' : 'Declined your application: ').$subtitle,
                    url: $conversation
                        ? route('chats.show', $conversation->id, absolute: false)
                        : route('offers.index', absolute: false),
                    imageUrl: $brandImage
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
     * Brand-side cancel of an ALREADY-ACCEPTED application, before any
     * Visit has been proposed — mirrors ApplicationController::cancel()'s
     * own accepted-no-visit branch almost exactly (same hard-delete, same
     * "once a Visit exists use VisitController::cancel() instead"
     * boundary, for the same reason: that path preserves the Visit's
     * history rather than destroying it via cascade). Deliberately a
     * SEPARATE endpoint from updateStatus() above rather than reusing its
     * 'rejected' branch — that branch logs 'offer_declined' for a
     * self-applied application, which reads wrong here ("declined" implies
     * never having accepted; this is withdrawing something already
     * agreed, so it logs 'offer_cancelled' instead, same wording
     * updateStatus() already uses for a brand withdrawing its OWN
     * still-pending proactive offer).
     */
    public function cancel(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $user = $request->user();

        $application->loadMissing('visit');

        abort_unless(
            $application->status === 'accepted' && ! $application->visit,
            422,
            'This application can no longer be cancelled.'
        );

        $application->loadMissing('influencerProfile.user', 'campaign.brandProfile', 'offer', 'conversation');

        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
        $influencerUser = $application->influencerProfile?->user;
        $brandTitle = $application->campaign->brandProfile?->business_name ?? 'The brand';

        // logEvent() before delete() so the 'offer_cancelled' card (and
        // the conversation itself, preserved via nullOnDelete() on
        // application_id) survives the hard-delete below — always exists
        // here, unlike the influencer's own cancel(), since an accepted
        // application always has a conversation by this point.
        if ($application->conversation) {
            $application->conversation->logEvent('offer_cancelled', $subtitle, $user->id);
        }

        if ($influencerUser) {
            AppNotification::send(
                recipient: $influencerUser,
                type: 'offer_cancelled',
                title: $brandTitle,
                body: 'Cancelled: '.$subtitle,
                url: $application->conversation
                    ? route('chats.show', $application->conversation->id, absolute: false)
                    : route('offers.index', absolute: false),
                imageUrl: $application->campaign->brandProfile?->profileImageUrl()
            );
        }

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Offer cancelled.',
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
            // 'proposed'/'scheduled'/'completed' — matches Visit::$status
            // directly; 'accepted' itself (no visit yet, nobody's
            // proposed a date) when there's no Visit row at all.
            return $application->visit?->status ?? 'accepted';
        }

        return 'pending';
    }

}
