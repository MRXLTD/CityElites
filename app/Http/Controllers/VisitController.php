<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One controller for the whole Visit lifecycle (propose -> accept ->
 * scheduled -> completed/cancelled -> rate) rather than split brand/
 * influencer controllers like Campaign/Offer/Application — a Visit is
 * inherently bidirectional (both sides act on the same record at
 * different points), unlike those, which have a clear single owner for
 * almost every action. Each method does its own auth/ownership check
 * instead of a shared middleware, matching every other controller in this
 * app (CampaignController::authorizeCampaign(), etc.).
 *
 * Every mutating action logs a chat event via Conversation::logEvent(),
 * passing this Visit's id so the resulting card is tappable
 * (Message::isClickableEventCard()) and reopens the same sheet a card on
 * the Applications page would.
 */
class VisitController extends Controller
{
    private const CODE_TTL_MINUTES = 10;

    private const MAX_CODE_MISSES = 5;

    /**
     * Either party can propose — the brand's first proposal, or either
     * side countering with an alternative date once the other side's
     * proposal doesn't work for them (there's no separate "decline"
     * action anymore — declining a date IS proposing a different one;
     * see accept() below for the only other thing that can happen to a
     * pending proposal besides a counter-proposal or cancel()).
     * updateOrCreate() handles first-proposal and every re-proposal
     * through one call, always resetting status back to 'proposed' and
     * clearing any stale scheduled_date — a fresh proposal always
     * supersedes whatever was there before, scheduled or not.
     */
    public function propose(Request $request, Application $application): JsonResponse
    {
        $user = $request->user();

        $application->loadMissing('campaign.brandProfile', 'influencerProfile.user');

        $this->authorizeEitherParty($user, $application);

        abort_unless($application->status === 'accepted', 422, 'This application has not been accepted yet.');

        $existingVisit = Visit::where('application_id', $application->id)->first();

        // Every sibling action (accept/cancel/generateCode/complete/rate)
        // re-checks the Visit's own current status before acting — this
        // one didn't, which meant a completed visit could be silently
        // reopened (updateOrCreate() would revert it straight back to
        // 'proposed', wiping scheduled_date/scheduled_at while leaving
        // completed_at/qr_token/pin_code/ratings untouched). 'no_show' is
        // allowed through deliberately — unlike a genuine cancellation, a
        // no-show doesn't end the collaboration, so re-proposing a new
        // date needs to stay possible for it.
        abort_unless(
            in_array($existingVisit?->status, [null, 'proposed', 'scheduled', 'no_show'], true),
            422,
            'This visit can no longer be re-proposed.'
        );

        $validated = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        // A re-proposal made while the visit is CURRENTLY 'scheduled' is a
        // reschedule of an already-confirmed date, not a first-time
        // proposal or an in-flight counter-proposal — captured before the
        // update below overwrites scheduled_date, so declineReschedule()
        // has something to revert to. Any other starting state (no visit
        // yet, still 'proposed' from an earlier round of negotiation, or
        // 'no_show') keeps today's plain "proposed" behavior/wording —
        // there's no confirmed date being overturned in those cases.
        $isReschedule = $existingVisit?->status === 'scheduled';

        // A counter-proposal made while a reschedule is still pending keeps
        // the SAME originally-confirmed date as its fallback — otherwise
        // countering would silently erase it, and the requester could no
        // longer decline back to the date both sides had agreed on.
        $previousScheduledDate = $isReschedule
            ? $existingVisit->scheduled_date
            : ($existingVisit?->status === 'proposed' ? $existingVisit->previous_scheduled_date : null);

        $visit = Visit::updateOrCreate(
            ['application_id' => $application->id],
            [
                'status' => 'proposed',
                'proposed_date' => $validated['date'],
                'proposed_by_user_id' => $user->id,
                'proposed_at' => now(),
                'scheduled_date' => null,
                'scheduled_at' => null,
                'previous_scheduled_date' => $previousScheduledDate,
                // Any new date invalidates the old date's reminder/ready
                // nudges (SendVisitReminders is idempotent via these two
                // columns, so leaving them set would silently skip the new
                // date's reminders) and any QR/PIN minted for the old date.
                'reminder_sent_at' => null,
                'ready_notified_at' => null,
                'qr_token' => null,
                'pin_code' => null,
                'code_expires_at' => null,
            ]
        );

        if ($isReschedule) {
            $this->logVisitEvent(
                $application,
                $visit,
                'visit_reschedule_requested',
                $user,
                $existingVisit->scheduled_date->format('M j, Y').' → '.$visit->proposed_date->format('M j, Y')
            );

            return response()->json([
                'success' => true,
                'message' => 'Reschedule requested.',
                'visit_id' => $visit->id,
            ]);
        }

        $this->logVisitEvent($application, $visit, 'visit_proposed', $user, $visit->proposed_date->format('M j, Y'));

        return response()->json([
            'success' => true,
            'message' => 'Visit date proposed.',
            'visit_id' => $visit->id,
        ]);
    }

    /**
     * Only the party who did NOT make the current pending proposal can
     * accept it (proposing your own date and then immediately "accepting"
     * it yourself isn't a real confirmation from the other side).
     */
    public function accept(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile', 'application.influencerProfile.user');
        $application = $visit->application;

        $this->authorizeEitherParty($user, $application);

        abort_unless($visit->status === 'proposed' && $visit->proposed_date !== null, 422, 'There is no pending visit proposal to accept.');
        abort_unless($visit->proposed_by_user_id !== $user->id, 422, 'Waiting on the other party to respond to your proposed date.');

        $visit->update([
            'status' => 'scheduled',
            'scheduled_date' => $visit->proposed_date,
            'scheduled_at' => now(),
            'previous_scheduled_date' => null,
        ]);

        $this->logVisitEvent($application, $visit, 'visit_scheduled', $user, $visit->scheduled_date->format('M j, Y'));

        return response()->json(['success' => true, 'message' => 'Visit scheduled!']);
    }

    /**
     * Either party — a real, final withdrawal, not just "let's pick a
     * different date" (that's propose() again, counter-proposing — see
     * that method's own docblock). Cancel is the stronger action: it
     * also rejects the underlying Application
     * itself (status -> 'rejected', same terminal value the pre-
     * acceptance decline flows already use — see BrandApplicationController
     * /ApplicationController's own updateStatus()), so propose() can't be
     * called again afterward (it requires an accepted application). Who
     * triggered it doesn't change the Application's resulting status,
     * only the event card's perspective-aware wording (matching how
     * offer_declined vs offer_cancelled already work) — the collaboration
     * is off either way.
     */
    public function cancel(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile', 'application.influencerProfile');
        $application = $visit->application;

        $this->authorizeEitherParty($user, $application);

        abort_unless(in_array($visit->status, ['proposed', 'scheduled'], true), 422, 'This visit can no longer be cancelled.');

        $visit->update([
            'status' => 'cancelled',
            'proposed_date' => null,
            'proposed_by_user_id' => null,
            'proposed_at' => null,
            'previous_scheduled_date' => null,
            'qr_token' => null,
            'pin_code' => null,
            'code_expires_at' => null,
        ]);

        $application->update(['status' => 'rejected']);

        $this->logVisitEvent($application, $visit, 'visit_cancelled', $user);

        return response()->json(['success' => true, 'message' => 'Visit cancelled and the application withdrawn.']);
    }

    /**
     * The "no" response to a reschedule request specifically — declining
     * simply reverts to the date that was already confirmed before the
     * reschedule was requested (previous_scheduled_date, captured by
     * propose() the moment it detected the visit was already 'scheduled'),
     * rather than ending the collaboration the way cancel() does. Only
     * meaningful for a reschedule: a first-time proposal (never
     * previously scheduled) has nothing to revert to, and keeps its
     * existing accept-or-counter-propose-or-cancel-only design — declining
     * a date IS proposing a different one there, unchanged (see
     * propose()'s own docblock). Same "only the party who did NOT make
     * the pending proposal can respond to it" asymmetry as accept().
     */
    public function declineReschedule(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile', 'application.influencerProfile.user');
        $application = $visit->application;

        $this->authorizeEitherParty($user, $application);

        abort_unless(
            $visit->status === 'proposed' && $visit->previous_scheduled_date !== null,
            422,
            'There is no pending reschedule request to decline.'
        );
        abort_unless($visit->proposed_by_user_id !== $user->id, 422, 'Waiting on the other party to respond to your reschedule request.');

        $restoredDate = $visit->previous_scheduled_date;

        abort_if(
            $restoredDate->toDateString() < now()->toDateString(),
            422,
            'The original date has already passed — propose a new date instead.'
        );

        $visit->update([
            'status' => 'scheduled',
            'scheduled_date' => $restoredDate,
            'scheduled_at' => now(),
            'proposed_date' => null,
            'proposed_by_user_id' => null,
            'proposed_at' => null,
            'previous_scheduled_date' => null,
        ]);

        $this->logVisitEvent($application, $visit, 'visit_reschedule_declined', $user, $restoredDate->format('M j, Y'));

        return response()->json(['success' => true, 'message' => 'Reschedule declined — the original date stays.']);
    }

    public function generateCode(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application');

        abort_unless($user && $user->account_type === 'influencer', 403);
        abort_unless($visit->application->influencer_profile_id === $user->influencerProfile?->id, 403);
        abort_unless($visit->status === 'scheduled', 422, 'This visit is not scheduled.');
        abort_unless($visit->isVisitDateReached(), 422, 'This visit cannot be completed before its scheduled date.');

        $visit->update([
            'qr_token' => Str::random(48),
            'pin_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'code_expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        return response()->json([
            'success' => true,
            'token' => $visit->qr_token,
            'pin' => $visit->pin_code,
            'expires_at' => $visit->code_expires_at->toIso8601String(),
            'expires_in_seconds' => self::CODE_TTL_MINUTES * 60,
        ]);
    }

    public function complete(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile', 'application.influencerProfile.user');
        $application = $visit->application;

        abort_unless($user && $user->account_type === 'brand', 403);
        abort_unless($application->campaign->brand_profile_id === $user->brandProfile?->id, 403);
        abort_unless($visit->status === 'scheduled', 422, 'This visit is not scheduled.');
        abort_unless($visit->isVisitDateReached(), 422, 'This visit cannot be completed before its scheduled date.');

        $validated = $request->validate([
            'token' => ['nullable', 'string'],
            'pin' => ['nullable', 'string'],
        ]);

        // validate() only includes a `nullable` key in the returned array
        // when it was actually present in the request — omitted entirely
        // (the common case here, since the client only ever sends ONE of
        // the two) leaves it absent, not null, so direct array access
        // would warn.
        $token = $validated['token'] ?? null;
        $pin = $validated['pin'] ?? null;

        abort_unless($token || $pin, 422, 'Scan the QR code or enter the 4-digit PIN.');
        abort_unless($visit->isCodeValid(), 422, 'This code has expired — ask the influencer to open Complete Offer again for a fresh one.');

        $matched = ($token && hash_equals($visit->qr_token ?? '', $token))
            || ($pin && hash_equals($visit->pin_code ?? '', $pin));

        if (! $matched) {
            // Per-code guess cap on top of the per-user route throttle: a
            // 4-digit PIN must not be brute-forceable within its 10-minute
            // life. Too many misses burn the code; the influencer simply
            // generates a fresh one.
            $attemptsKey = 'visit-code-misses:'.$visit->id.':'.$visit->code_expires_at?->timestamp;
            $misses = (int) Cache::get($attemptsKey, 0) + 1;
            Cache::put($attemptsKey, $misses, now()->addMinutes(self::CODE_TTL_MINUTES));

            if ($misses >= self::MAX_CODE_MISSES) {
                $visit->update(['qr_token' => null, 'pin_code' => null, 'code_expires_at' => null]);
                Cache::forget($attemptsKey);

                abort(422, 'Too many incorrect codes — ask the influencer to open Complete Offer again for a fresh one.');
            }

            abort(422, 'That code did not match. Please try again.');
        }

        $visit->update([
            'status' => 'completed',
            'completed_at' => now(),
            'completed_by_user_id' => $user->id,
        ]);

        $this->logVisitEvent($application, $visit, 'visit_completed', $user);

        return response()->json(['success' => true, 'message' => 'Visit completed!']);
    }

    /**
     * Influencer only — submits (or resubmits, after 'changes_requested')
     * the content link/note for a completed 'advertisement' visit.
     * 'review'-type offers never reach this (no UI path calls it, but the
     * collaboration_type check here is the real gate regardless).
     */
    public function submitContent(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile.user', 'application.influencerProfile.user', 'application.offer');
        $application = $visit->application;

        abort_unless($user && $user->account_type === 'influencer', 403);
        abort_unless($application->influencer_profile_id === $user->influencerProfile?->id, 403);
        abort_unless($visit->status === 'completed', 422, 'This visit has not been completed yet.');
        abort_unless($visit->requiresContentApproval(), 422, 'This offer does not require content approval.');
        abort_unless(
            in_array($visit->content_status, [null, 'changes_requested'], true),
            422,
            'Content has already been submitted for review.'
        );

        $validated = $request->validate([
            'content_url' => ['nullable', 'url', 'max:2048'],
            'content_note' => ['nullable', 'string', 'max:2000'],
        ]);

        // Both nullable — a content_url isn't always possible (e.g. an
        // Instagram Story has no permalink), so a note alone (what was
        // posted, where) is an acceptable submission on its own. At
        // least one of the two is required so an empty submission can't
        // go through.
        abort_unless(($validated['content_url'] ?? null) || ($validated['content_note'] ?? null), 422, 'Please provide a content link or a note describing what was posted.');

        $visit->update([
            'content_status' => 'pending',
            'content_url' => $validated['content_url'] ?? null,
            'content_note' => $validated['content_note'] ?? null,
            'content_submitted_at' => now(),
            'content_reviewed_at' => null,
            'content_reviewed_by_user_id' => null,
            'content_review_note' => null,
        ]);

        $this->logContentEvent($application, $visit, 'content_submitted', $user);

        return response()->json(['success' => true, 'message' => 'Content submitted for review!']);
    }

    /**
     * Brand only — approves or requests changes on a pending content
     * submission.
     */
    public function reviewContent(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application.campaign.brandProfile.user', 'application.influencerProfile.user');
        $application = $visit->application;

        abort_unless($user && $user->account_type === 'brand', 403);
        abort_unless($application->campaign->brand_profile_id === $user->brandProfile?->id, 403);
        abort_unless($visit->content_status === 'pending', 422, 'There is no content pending review.');

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,changes_requested'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $visit->update([
            'content_status' => $validated['decision'],
            'content_reviewed_at' => now(),
            'content_reviewed_by_user_id' => $user->id,
            'content_review_note' => $validated['review_note'] ?? null,
        ]);

        $eventType = $validated['decision'] === 'approved' ? 'content_approved' : 'content_changes_requested';
        $this->logContentEvent($application, $visit, $eventType, $user);

        return response()->json([
            'success' => true,
            'message' => $validated['decision'] === 'approved' ? 'Content approved!' : 'Changes requested.',
        ]);
    }

    public function rate(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing('application');
        $application = $visit->application;

        $this->authorizeEitherParty($user, $application);

        abort_unless($visit->status === 'completed', 422, 'This visit has not been completed yet.');

        $validated = $request->validate([
            'recommended' => ['required', 'boolean'],
        ]);

        if ($user->account_type === 'brand') {
            abort_unless($visit->brand_rated_influencer_at === null, 422, 'You already rated this collaboration.');

            $visit->update([
                'brand_rated_influencer' => $validated['recommended'],
                'brand_rated_influencer_at' => now(),
            ]);
        } else {
            abort_unless($visit->influencer_rated_brand_at === null, 422, 'You already rated this collaboration.');

            $visit->update([
                'influencer_rated_brand' => $validated['recommended'],
                'influencer_rated_brand_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thanks for your rating!',
            'mutually_rated' => $visit->fresh()->isMutuallyRated(),
        ]);
    }

    /**
     * JSON detail for whichever sheet is opening — perspective-aware: the
     * QR/PIN only ever go to the influencer (never echoed back to the
     * brand), and the other party's rating is only included once both
     * sides have rated (Visit::isMutuallyRated()) — the anti-retaliation
     * blind-rating gate applies to what this endpoint reveals too, not
     * just to the score calculation.
     */
    public function show(Request $request, Visit $visit): JsonResponse
    {
        $user = $request->user();

        $visit->loadMissing(
            'application.campaign.brandProfile.user',
            'application.influencerProfile.user',
            'application.offer',
        );
        $application = $visit->application;

        $this->authorizeEitherParty($user, $application);

        $isBrand = $user->account_type === 'brand';
        $mutuallyRated = $visit->isMutuallyRated();

        return response()->json([
            'id' => $visit->id,
            'application_id' => $application->id,
            'status' => $visit->status,
            'campaign_name' => $application->campaign->name,
            'business_name' => $application->campaign->brandProfile->business_name,
            'influencer_name' => $application->influencerProfile->known_as ?: $application->influencerProfile->user->name,
            'proposed_date' => $visit->proposed_date?->format('Y-m-d'),
            'proposed_by_brand' => $visit->proposed_by_user_id === $application->campaign->brandProfile->user_id,
            'previous_scheduled_date' => $visit->previous_scheduled_date?->format('Y-m-d'),
            'scheduled_date' => $visit->scheduled_date?->format('Y-m-d'),
            'is_visit_date_reached' => $visit->isVisitDateReached(),
            'is_brand' => $isBrand,
            'token' => (! $isBrand && $visit->isCodeValid()) ? $visit->qr_token : null,
            'pin' => (! $isBrand && $visit->isCodeValid()) ? $visit->pin_code : null,
            'code_expires_at' => (! $isBrand && $visit->isCodeValid()) ? $visit->code_expires_at->toIso8601String() : null,
            'my_rating' => $isBrand ? $visit->brand_rated_influencer : $visit->influencer_rated_brand,
            'has_rated' => $isBrand ? $visit->brand_rated_influencer_at !== null : $visit->influencer_rated_brand_at !== null,
            'mutually_rated' => $mutuallyRated,
            'other_party_rating' => $mutuallyRated ? ($isBrand ? $visit->influencer_rated_brand : $visit->brand_rated_influencer) : null,
            'collaboration_type' => $application->offer?->collaboration_type,
            'requires_content_approval' => $visit->requiresContentApproval(),
            'content_status' => $visit->content_status,
            'content_url' => $visit->content_url,
            'content_note' => $visit->content_note,
            'content_review_note' => $visit->content_review_note,
        ]);
    }

    private function authorizeEitherParty($user, Application $application): void
    {
        abort_unless($user, 403);

        $isBrandOwner = $user->account_type === 'brand' && $application->campaign->brand_profile_id === $user->brandProfile?->id;
        $isInfluencerOwner = $user->account_type === 'influencer' && $application->influencer_profile_id === $user->influencerProfile?->id;

        abort_unless($isBrandOwner || $isInfluencerOwner, 403);
    }

    private function logVisitEvent(Application $application, Visit $visit, string $eventType, User $actor, ?string $dateLabel = null): void
    {
        // Defensive only — a Visit action requires the application to
        // already be accepted, so the conversation should already exist
        // by this point.
        $conversation = Conversation::findOrCreateForApplication($application);

        $name = $application->offer?->displayName() ?? $application->campaign->name;
        $subtitle = $dateLabel ? "{$name} · {$dateLabel}" : $name;

        $conversation->logEvent($eventType, $subtitle, $actor->id, null, $visit->id);

        // Every visit step that needs the other party to act or know is
        // notified: a proposal awaits their answer, a cancellation ends
        // the collaboration. (Completion happens face to face, so it
        // isn't.)
        $notifiableTypes = ['visit_proposed', 'visit_scheduled', 'visit_cancelled', 'visit_reschedule_requested', 'visit_reschedule_declined'];

        if (in_array($eventType, $notifiableTypes, true)) {
            $recipient = $conversation->otherUser($actor);

            if ($recipient) {
                $body = match ($eventType) {
                    'visit_reschedule_requested' => 'Reschedule requested: '.$subtitle,
                    'visit_reschedule_declined' => 'Reschedule declined — kept: '.$subtitle,
                    'visit_proposed' => 'Proposed a visit date: '.$subtitle,
                    'visit_cancelled' => 'Cancelled the visit: '.$subtitle,
                    default => 'Visit scheduled: '.$subtitle,
                };

                AppNotification::send(
                    recipient: $recipient,
                    type: $eventType,
                    title: $conversation->otherPartyName($recipient),
                    body: $body,
                    url: route('chats.show', $conversation->id, absolute: false),
                    imageUrl: $conversation->otherPartyImageUrl($recipient)
                );
            }
        }
    }

    /**
     * Same "log the event card, notify the other party" shape as
     * logVisitEvent() above, kept separate rather than merged into it —
     * these three always notify (unlike logVisitEvent()'s single
     * "visit_scheduled only" special case) and always target the OTHER
     * party from whoever acted, never conditionally.
     */
    private function logContentEvent(Application $application, Visit $visit, string $eventType, User $actor): void
    {
        $conversation = Conversation::findOrCreateForApplication($application);
        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;

        $conversation->logEvent($eventType, $subtitle, $actor->id, null, $visit->id);

        $recipient = $conversation->otherUser($actor);

        if ($recipient) {
            $body = match ($eventType) {
                'content_submitted' => 'Content submitted for review: '.$subtitle,
                'content_approved' => 'Content approved: '.$subtitle,
                'content_changes_requested' => 'Changes requested: '.$subtitle,
                default => $subtitle,
            };

            AppNotification::send(
                recipient: $recipient,
                type: $eventType,
                title: $conversation->otherPartyName($recipient),
                body: $body,
                url: route('chats.show', $conversation->id, absolute: false),
                imageUrl: $conversation->otherPartyImageUrl($recipient)
            );
        }
    }
}
