<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use App\Services\CampaignEligibilityService;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Every change to a Collaboration goes through here. One method per
 * transition: it checks who may do it, checks the current state, writes the
 * new state and an event row in one transaction, then dispatches
 * CollaborationTransitioned after commit.
 *
 *   requested -> confirmed -> checked_in -> delivered -> completed
 *   exits: declined, expired, cancelled, no_show      (waitlisted sits beside requested)
 *
 * See docs/architecture/collaboration.md.
 */
class CollaborationMachine
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibility,
        private readonly TierResolver $tiers,
    ) {}

    // ------------------------------------------------------------------
    // Creating a collaboration
    // ------------------------------------------------------------------

    /** A creator asks for a place (or is confirmed at once by Instant Book). */
    public function request(
        InfluencerProfile $creator,
        Offer $offer,
        ?OfferSlot $slot = null,
        ?string $note = null,
        int $partySize = 1,
        ?int $locationId = null,
    ): Collaboration {
        return $this->create($creator, $offer, $slot, $note, $partySize, $locationId, 'influencer', $creator->user);
    }

    /** A brand invites one creator directly. The creator decides. */
    public function invite(
        User $brandUser,
        InfluencerProfile $creator,
        Offer $offer,
        ?OfferSlot $slot = null,
        ?string $note = null,
        ?int $locationId = null,
    ): Collaboration {
        $offer->loadMissing('campaign.brandProfile');
        if ($offer->campaign->brandProfile->user_id !== $brandUser->id) {
            throw CollaborationException::forbidden('not_your_offer');
        }

        return $this->create($creator, $offer, $slot, $note, 1, $locationId, 'brand', $brandUser);
    }

    private function create(
        InfluencerProfile $creator,
        Offer $offer,
        ?OfferSlot $slot,
        ?string $note,
        int $partySize,
        ?int $locationId,
        string $initiatedBy,
        User $actor,
    ): Collaboration {
        $offer->loadMissing('campaign.brandProfile', 'campaign.niches', 'platforms');
        $campaign = $offer->campaign;

        if ($campaign->status !== 'active' || $campaign->brandProfile?->user?->isSuspended()) {
            throw CollaborationException::notBookable('campaign_inactive');
        }
        if ($creator->user?->isSuspended()) {
            throw CollaborationException::forbidden('member_suspended');
        }
        if (! $offer->isBookable()) {
            throw CollaborationException::notBookable('offer_ended');
        }
        // Every booking needs a date: without one there is no "today", so no pass, no check-in and no sweep.
        if (! $slot) {
            throw CollaborationException::notBookable('date_required');
        }
        if ($slot->offer_id !== $offer->id) {
            throw CollaborationException::notBookable('slot_mismatch');
        }
        if ($slot->is_blackout || $slot->starts_at->isPast()) {
            throw CollaborationException::notBookable('slot_unavailable');
        }

        $maxParty = $slot ? $slot->party_size_max : ((int) $offer->guests_allowed + 1);
        if ($partySize < 1 || $partySize > max(1, $maxParty)) {
            throw CollaborationException::notBookable('party_size');
        }

        $inputs = $this->eligibility->inputsFor($creator);
        $eligible = $this->eligibility->isEligible($campaign, $offer, $inputs);
        if ($initiatedBy === 'influencer' && ! $eligible && ! $offer->allow_ineligible_to_apply) {
            throw CollaborationException::notEligible($this->eligibility->explain($campaign, $offer, $inputs));
        }

        $location = $this->resolveLocation($offer, $locationId);

        try {
            $collaboration = DB::transaction(function () use ($creator, $offer, $slot, $note, $partySize, $initiatedBy, $actor, $eligible, $location, $campaign) {
                $lockedSlot = $slot ? OfferSlot::query()->whereKey($slot->id)->lockForUpdate()->first() : null;
                $full = $lockedSlot?->isFull() ?? false;
                // A waitlist place is something a creator asks for; a creator cannot accept one, so a brand cannot invite into a full date.
                if ($full && $initiatedBy === 'brand') {
                    throw CollaborationException::slotFull();
                }

                $instant = $initiatedBy === 'influencer'
                    && $eligible
                    && $lockedSlot?->instant_book
                    && ! $full
                    && $this->tierAllows($lockedSlot->instant_min_tier, $creator);

                $status = $instant ? Status::Confirmed : ($full ? Status::Waitlisted : Status::Requested);

                $collaboration = Collaboration::query()->create([
                    'offer_id' => $offer->id,
                    'offer_slot_id' => $lockedSlot?->id,
                    'influencer_profile_id' => $creator->id,
                    'brand_profile_id' => $campaign->brand_profile_id,
                    'brand_location_id' => $location,
                    'status' => $status,
                    'initiated_by' => $initiatedBy,
                    'party_size' => $partySize,
                    'intro_note' => $note,
                    'confirmed_at' => $instant ? now() : null,
                ]);

                $this->record($collaboration, $instant ? 'confirmed' : ($full ? 'waitlisted' : 'requested'), $actor, null, $status, [
                    'instant' => $instant,
                    'initiated_by' => $initiatedBy,
                ]);

                return $collaboration;
            });
        } catch (UniqueConstraintViolationException) {
            throw CollaborationException::alreadyRequested();
        }

        return $collaboration->load('slot', 'offer');
    }

    // ------------------------------------------------------------------
    // Deciding
    // ------------------------------------------------------------------

    public function accept(Collaboration $collaboration, User $actor): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            $this->requireReceiver($c, $actor);
            $this->requireState($c, [Status::Requested], 'accept');

            if ($c->slot) {
                $slot = OfferSlot::query()->whereKey($c->offer_slot_id)->lockForUpdate()->first();
                // The hourly sweep expires it soon; until then a started date cannot be accepted either.
                if ($slot->starts_at->isPast()) {
                    throw CollaborationException::notBookable('slot_started');
                }
                if ($slot->isFull($c->id)) {
                    throw CollaborationException::slotFull();
                }
            }

            return $this->move($c, Status::Confirmed, 'confirmed', $actor, ['confirmed_at' => now()]);
        });
    }

    public function decline(Collaboration $collaboration, User $actor, ?string $reason = null): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $reason) {
            $this->requireReceiver($c, $actor);
            $this->requireState($c, [Status::Requested, Status::Waitlisted], 'decline');

            return $this->move($c, Status::Declined, 'declined', $actor, [], ['reason' => $reason]);
        });
    }

    /** Either party ends the deal before the visit. A freed place promotes the waitlist. */
    public function cancel(Collaboration $collaboration, User $actor, ?string $reason = null): Collaboration
    {
        $freedSlotId = null;

        $result = $this->locked($collaboration, function (Collaboration $c) use ($actor, $reason, &$freedSlotId) {
            $party = $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            $this->requireState($c, [Status::Requested, Status::Waitlisted, Status::Confirmed], 'cancel');

            $wasHolding = $c->status->holdsCapacity();
            $late = $c->status === Status::Confirmed
                && $c->slot
                && $c->slot->starts_at->lte(now()->addHours((int) config('collaboration.late_cancel_hours')));

            $moved = $this->move($c, Status::Cancelled, 'cancelled', $actor, [
                'cancelled_at' => now(),
                'cancelled_by' => $party,
                'cancel_reason' => $reason,
            ], ['late' => $late, 'reason' => $reason, 'by' => $party]);

            if ($wasHolding) {
                $freedSlotId = $c->offer_slot_id;
            }

            return $moved;
        });

        if ($freedSlotId) {
            $this->promoteWaitlist($freedSlotId);
        }

        return $result;
    }

    /**
     * Admin override: ends a deal from any live state (ops, abuse, disputes).
     * Recorded like any other cancellation, with the admin as actor.
     */
    public function adminCancel(Collaboration $collaboration, User $admin, string $reason): Collaboration
    {
        $freedSlotId = null;

        $result = $this->locked($collaboration, function (Collaboration $c) use ($admin, $reason, &$freedSlotId) {
            if ($admin->account_type !== 'admin') {
                throw CollaborationException::forbidden('admin_only');
            }
            $this->requireState($c, [Status::Requested, Status::Waitlisted, Status::Confirmed, Status::CheckedIn, Status::Delivered, Status::Disputed], 'cancel');

            $freedSlotId = $c->status->holdsCapacity() ? $c->offer_slot_id : null;

            return $this->move($c, Status::Cancelled, 'cancelled', $admin, [
                'cancelled_at' => now(),
                'cancelled_by' => 'admin',
                'cancel_reason' => $reason,
            ], ['by' => 'admin', 'reason' => $reason]);
        });

        if ($freedSlotId) {
            $this->promoteWaitlist($freedSlotId);
        }

        return $result;
    }

    /**
     * Admin override: moves a live booking to another date of the same
     * invitation (any pending reschedule is dropped, a PIN voided, reminders
     * reset). Recorded as a reschedule with the admin as actor.
     */
    public function adminMove(Collaboration $collaboration, User $admin, int $slotId, string $reason): Collaboration
    {
        $freedSlotId = null;

        $result = $this->locked($collaboration, function (Collaboration $c) use ($admin, $slotId, $reason, &$freedSlotId) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::Requested, Status::Waitlisted, Status::Confirmed], 'move');
            $slot = OfferSlot::query()->whereKey($slotId)->lockForUpdate()->first();
            if (! $slot || (int) $slot->offer_id !== (int) $c->offer_id || $slot->is_blackout || $slot->starts_at->isPast() || (int) $slot->id === (int) $c->offer_slot_id) {
                throw CollaborationException::notBookable('slot');
            }
            if ($c->status->holdsCapacity() && $slot->isFull($c->id)) {
                throw CollaborationException::slotFull();
            }
            $freedSlotId = $c->status->holdsCapacity() ? $c->offer_slot_id : null;
            $c->forceFill([
                'offer_slot_id' => $slot->id,
                'proposed_slot_id' => null, 'reschedule_by_user_id' => null, 'reschedule_at' => null,
                'pass_token' => null, 'pass_pin' => null, 'pass_expires_at' => null,
                'reminder_sent_at' => null, 'day_of_notified_at' => null,
            ])->save();
            $c->load('slot');
            $this->record($c, 'rescheduled', $admin, $c->status, $c->status, ['slot_id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601String(), 'any_time' => (bool) $slot->any_time, 'by' => 'admin', 'reason' => $reason]);

            return $c;
        });

        if ($freedSlotId) {
            $this->promoteWaitlist($freedSlotId);
        }

        return $result;
    }

    /**
     * Admin override: the creator did visit. From a confirmed booking (no scan
     * happened) or a no-show the sweep flagged by mistake. Attendance completes.
     */
    public function adminCheckIn(Collaboration $collaboration, User $admin, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::Confirmed, Status::NoShow], 'mark attended');
            // A no-show is closed, so the creator may have asked again since: one live booking per creator and invitation.
            if ($c->status === Status::NoShow && Collaboration::query()->where('offer_id', $c->offer_id)->where('influencer_profile_id', $c->influencer_profile_id)
                ->whereIn('status', Status::activeValues())->exists()) {
                throw CollaborationException::alreadyRequested();
            }

            return $this->arrive($c, $admin, 'admin', ['reason' => $reason]);
        });
    }

    /** Admin override: completes a visit whose delivery is stuck (checked in or delivered). */
    public function adminComplete(Collaboration $collaboration, User $admin, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::CheckedIn, Status::Delivered], 'complete');

            return $this->move($c, Status::Completed, 'completed', $admin, ['completed_at' => now()], ['by' => 'admin', 'reason' => $reason]);
        });
    }

    /**
     * Admin override: confirms a request or a waitlisted place on behalf of
     * whoever had to decide (a brand or creator that cannot be reached).
     */
    public function adminConfirm(Collaboration $collaboration, User $admin, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::Requested, Status::Waitlisted], 'confirm');
            $slot = $c->offer_slot_id ? OfferSlot::query()->whereKey($c->offer_slot_id)->lockForUpdate()->first() : null;
            if (! $slot || $slot->starts_at->isPast()) {
                throw CollaborationException::notBookable('slot_started');
            }
            if ($slot->isFull($c->id)) {
                throw CollaborationException::slotFull();
            }

            return $this->move($c, Status::Confirmed, 'confirmed', $admin, ['confirmed_at' => now()], ['by' => 'admin', 'reason' => $reason]);
        });
    }

    /**
     * Admin override: sets or clears either side's rating (null = not rated
     * yet, so that side may rate again). Standing follows at once; the blind
     * rule is unchanged: both must be in before either party sees them.
     */
    public function adminRate(Collaboration $collaboration, User $admin, ?bool $brandRatesCreator, ?bool $creatorRatesBrand, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $brandRatesCreator, $creatorRatesBrand, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::CheckedIn, Status::Delivered, Status::Completed], 'change the ratings of');
            $wasRevealed = $c->brand_rated_at !== null && $c->creator_rated_at !== null;
            $c->forceFill([
                'brand_rates_creator' => $brandRatesCreator,
                'brand_rated_at' => $brandRatesCreator === null ? null : ($c->brand_rated_at ?? now()),
                'creator_rates_brand' => $creatorRatesBrand,
                'creator_rated_at' => $creatorRatesBrand === null ? null : ($c->creator_rated_at ?? now()),
            ]);
            if (! $c->isDirty()) {
                return $c;
            }
            $c->save();
            $this->record($c, 'rating_changed', $admin, $c->status, $c->status, ['by' => 'admin', 'reason' => $reason]);
            if (! $wasRevealed && $c->brand_rated_at !== null && $c->creator_rated_at !== null) {
                $this->record($c, 'ratings_revealed', null, $c->status, $c->status);
            }

            return $c;
        });
    }

    /**
     * The invitation, collection or account behind a live booking is being
     * deleted: ends it from any live state so the other party is told
     * (see Removal, the only caller).
     */
    public function closeForRemoval(Collaboration $collaboration, ?User $actor, string $by, string $reason, bool $promote): Collaboration
    {
        $freedSlotId = null;

        $result = $this->locked($collaboration, function (Collaboration $c) use ($actor, $by, $reason, &$freedSlotId) {
            if (! $c->status->isActive()) {
                return $c;
            }
            $freedSlotId = $c->status->holdsCapacity() ? $c->offer_slot_id : null;

            return $this->move($c, Status::Cancelled, 'cancelled', $actor, [
                'cancelled_at' => now(),
                'cancelled_by' => $by,
                'cancel_reason' => $reason,
            ], ['by' => $by, 'reason' => $reason]);
        });

        if ($promote && $freedSlotId) {
            $this->promoteWaitlist($freedSlotId);
        }

        return $result;
    }

    /** A date's capacity grew: as many waitlisted requests move up as places were added. */
    public function placesAdded(OfferSlot $slot, int $places): int
    {
        $promoted = 0;
        while ($promoted < $places && $this->promoteWaitlist((int) $slot->id)) {
            $promoted++;
        }

        return $promoted;
    }

    private function requireAdmin(User $user): void
    {
        if ($user->account_type !== 'admin') {
            throw CollaborationException::forbidden('admin_only');
        }
    }

    /** The oldest waitlisted request becomes a normal request and the brand is told. */
    public function promoteWaitlist(int $slotId): ?Collaboration
    {
        return DB::transaction(function () use ($slotId) {
            $slot = OfferSlot::query()->whereKey($slotId)->lockForUpdate()->first();
            if (! $slot || $slot->isFull()) {
                return null;
            }

            $next = Collaboration::query()
                ->where('offer_slot_id', $slotId)
                ->where('status', Status::Waitlisted->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            return $next ? $this->move($next, Status::Requested, 'promoted', null) : null;
        });
    }

    // ------------------------------------------------------------------
    // The visit
    // ------------------------------------------------------------------

    /**
     * The creator generates the pass on the day. Returns what the client needs
     * to draw the QR code and show the PIN.
     *
     * @return array{token: string, pin: string, expires_at: CarbonInterface}
     */
    public function issuePass(Collaboration $collaboration, User $actor): array
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            if ($actor->id !== $c->influencerUserId()) {
                throw CollaborationException::forbidden('creator_only');
            }
            $this->requireState($c, [Status::Confirmed], 'issue a pass for');

            if (! $c->isVisitDay()) {
                throw CollaborationException::pass('not_today');
            }

            // The Member card is the pass; this PIN is the fallback when it cannot be scanned, one per completion.
            $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $expires = now()->addMinutes((int) config('collaboration.pass_minutes'));

            $c->forceFill(['pass_token' => null, 'pass_pin' => $pin, 'pass_expires_at' => $expires])->save();
            $this->record($c, 'pass_issued', $actor, $c->status, $c->status);

            return ['pin' => $pin, 'expires_at' => $expires];
        });
    }

    /** The brand types the creator's PIN for this booking. Throttled, and repeated misses burn the PIN. */
    public function checkIn(Collaboration $collaboration, User $actor, string $code): Collaboration
    {
        $limiterKey = 'collab-checkin:'.$actor->id;
        $limit = (int) config('collaboration.checkin_attempts_per_minute');
        if (RateLimiter::tooManyAttempts($limiterKey, $limit)) {
            throw CollaborationException::tooManyAttempts();
        }
        RateLimiter::hit($limiterKey, 60);

        $error = null;
        $result = $this->locked($collaboration, function (Collaboration $c) use ($actor, $code, &$error) {
            if ($actor->id !== $c->brandUserId()) {
                throw CollaborationException::forbidden('brand_only');
            }
            $this->requireState($c, [Status::Confirmed], 'check in');

            if (! $c->pass_pin || ! $c->pass_expires_at || $c->pass_expires_at->isPast()) {
                $error = 'expired';

                return $c;
            }

            $code = trim($code);
            $hit = hash_equals((string) $c->pass_pin, $code);

            if (! $hit) {
                $missKey = 'collab-miss:'.$c->id.':'.$c->pass_expires_at->timestamp;
                Cache::add($missKey, 0, now()->addMinutes(15));
                $misses = (int) Cache::increment($missKey);

                if ($misses >= (int) config('collaboration.pass_max_misses')) {
                    $c->forceFill(['pass_token' => null, 'pass_pin' => null, 'pass_expires_at' => null])->save();
                    $this->record($c, 'pass_burned', $actor, $c->status, $c->status);
                    $error = 'locked';
                } else {
                    $error = 'invalid';
                }

                return $c;
            }

            return $this->arrive($c, $actor, 'pin');
        });

        if ($error) {
            throw CollaborationException::pass($error);
        }

        return $result;
    }

    /**
     * The brand scanned the creator's Member card, compared the photo and
     * confirmed. The card must belong to this booking's creator, on the day.
     */
    public function checkInByCard(Collaboration $collaboration, User $actor, string $memberCode, string $method = 'card'): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $memberCode, $method) {
            if ($actor->id !== $c->brandUserId()) {
                throw CollaborationException::forbidden('brand_only');
            }
            $this->requireState($c, [Status::Confirmed], 'check in');
            $c->loadMissing('influencer.user', 'slot');
            if (! hash_equals((string) $c->influencer?->user?->code, strtoupper(trim($memberCode)))) {
                throw CollaborationException::pass('wrong_card');
            }
            if (! $c->isVisitDay()) {
                throw CollaborationException::pass('not_today');
            }

            return $this->arrive($c, $actor, in_array($method, ['card', 'card_number'], true) ? $method : 'card');
        });
    }

    /** The visit happened. Attendance has no delivery step: the check-in is the proof, so it completes at once. */
    /** @param array<string, mixed> $payload */
    private function arrive(Collaboration $c, User $actor, string $method, array $payload = []): Collaboration
    {
        $attendance = $c->isAttendance();

        return $this->move($c, $attendance ? Status::Completed : Status::CheckedIn, 'checked_in', $actor, [
            'checked_in_at' => now(),
            ...($attendance ? ['completed_at' => now()] : []),
            'pass_token' => null,
            'pass_pin' => null,
            'pass_expires_at' => null,
        ], ['method' => $method] + $payload);
    }

    // ------------------------------------------------------------------
    // Delivery
    /**
     * Blind mutual rating, as in the original app: each side says yes/no once
     * after the visit; neither sees the other's until both have rated.
     */
    public function rate(Collaboration $collaboration, User $actor, bool $positive): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $positive) {
            $party = $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            $this->requireState($c, [Status::CheckedIn, Status::Delivered, Status::Completed], 'rate');
            [$col, $at] = $party === 'brand' ? ['brand_rates_creator', 'brand_rated_at'] : ['creator_rates_brand', 'creator_rated_at'];
            if ($c->{$at} !== null) {
                throw CollaborationException::alreadyRated();
            }
            $c->forceFill([$col => $positive, $at => now()])->save();
            $this->record($c, 'rated', $actor, $c->status, $c->status);
            if ($c->brand_rated_at !== null && $c->creator_rated_at !== null) {
                $this->record($c, 'ratings_revealed', null, $c->status, $c->status);
            }

            return $c;
        });
    }

    /** Either side proposes another date (slot) of the same invitation; the other decides. */
    public function proposeReschedule(Collaboration $collaboration, User $actor, int $slotId): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $slotId) {
            $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            $this->requireState($c, [Status::Confirmed], 'reschedule');
            $slot = OfferSlot::query()->whereKey($slotId)->lockForUpdate()->first();
            if (! $slot || (int) $slot->offer_id !== (int) $c->offer_id || $slot->is_blackout || $slot->starts_at->isPast() || (int) $slot->id === (int) $c->offer_slot_id) {
                throw CollaborationException::notBookable('slot');
            }
            if ($slot->isFull()) {
                throw CollaborationException::slotFull();
            }
            $c->forceFill(['proposed_slot_id' => $slot->id, 'reschedule_by_user_id' => $actor->id, 'reschedule_at' => now()])->save();
            $this->record($c, 'reschedule_requested', $actor, $c->status, $c->status, ['slot_id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601String(), 'any_time' => (bool) $slot->any_time]);

            return $c;
        });
    }

    /** The other side accepts the proposed date: the booking moves, any pass is voided. */
    public function acceptReschedule(Collaboration $collaboration, User $actor): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            $this->requirePendingReschedule($c, $actor, true);
            $slot = OfferSlot::query()->whereKey($c->proposed_slot_id)->lockForUpdate()->first();
            if (! $slot || $slot->starts_at->isPast()) {
                throw CollaborationException::notBookable('slot');
            }
            if ($slot->isFull($c->id)) {
                throw CollaborationException::slotFull();
            }
            $c->forceFill([
                'offer_slot_id' => $slot->id,
                'proposed_slot_id' => null, 'reschedule_by_user_id' => null, 'reschedule_at' => null,
                'pass_token' => null, 'pass_pin' => null, 'pass_expires_at' => null,
                // A new date gets its own reminders.
                'reminder_sent_at' => null, 'day_of_notified_at' => null,
            ])->save();
            $c->load('slot');
            $this->record($c, 'rescheduled', $actor, $c->status, $c->status, ['slot_id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601String(), 'any_time' => (bool) $slot->any_time]);

            return $c;
        });
    }

    /** The other side declines, or the proposer withdraws: the original date stands. */
    public function declineReschedule(Collaboration $collaboration, User $actor): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            $this->requirePendingReschedule($c, $actor, false);
            $c->forceFill(['proposed_slot_id' => null, 'reschedule_by_user_id' => null, 'reschedule_at' => null])->save();
            $this->record($c, 'reschedule_declined', $actor, $c->status, $c->status);

            return $c;
        });
    }

    private function requirePendingReschedule(Collaboration $c, User $actor, bool $otherSideOnly): void
    {
        $c->partyOf($actor) ?? throw CollaborationException::forbidden();
        if ($c->proposed_slot_id === null) {
            throw CollaborationException::invalidTransition($c->status, 'answer a reschedule for');
        }
        if ($otherSideOnly && (int) $c->reschedule_by_user_id === $actor->id) {
            throw CollaborationException::forbidden('other_party_only');
        }
    }

    // ------------------------------------------------------------------

    public function deliver(Collaboration $collaboration, User $actor, ?string $url = null, ?string $note = null): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $url, $note) {
            if ($actor->id !== $c->influencerUserId()) {
                throw CollaborationException::forbidden('creator_only');
            }
            $this->requireState($c, [Status::CheckedIn], 'deliver');

            if (blank($url) && blank($note)) {
                throw CollaborationException::missing('proof');
            }

            $resubmitted = $c->changes_requested_at !== null;

            return $this->move($c, Status::Delivered, 'delivered', $actor, [
                'delivered_at' => now(),
                'delivery_url' => $url,
                'delivery_note' => $note,
                'delivery_rounds' => (int) $c->delivery_rounds + 1,
            ], $resubmitted ? ['resubmitted' => true] : []);
        });
    }

    public function approve(Collaboration $collaboration, User $actor): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            if ($actor->id !== $c->brandUserId()) {
                throw CollaborationException::forbidden('brand_only');
            }
            $this->requireState($c, [Status::Delivered], 'approve');

            return $this->move($c, Status::Completed, 'completed', $actor, ['completed_at' => now()]);
        });
    }

    /**
     * Advertisement only (the brand scripted it; a review is the creator's
     * call): the brand sends the delivery back with what to change. The
     * booking returns to checked_in so the creator can resubmit.
     */
    public function requestChanges(Collaboration $collaboration, User $actor, string $note): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $note) {
            if ($actor->id !== $c->brandUserId()) {
                throw CollaborationException::forbidden('brand_only');
            }
            $this->requireState($c, [Status::Delivered], 'request changes for');
            if (! $c->requiresContentApproval()) {
                throw CollaborationException::advertisementOnly();
            }

            return $this->move($c, Status::CheckedIn, 'changes_requested', $actor, [
                'changes_note' => $note,
                'changes_requested_at' => now(),
            ], ['note' => $note]);
        });
    }

    // ------------------------------------------------------------------
    // Scheduled housekeeping
    // ------------------------------------------------------------------

    /**
     * Run hourly. Confirmed bookings whose slot has ended without a check-in
     * become no-shows; unanswered requests for a slot that has started expire;
     * delivered work the brand never answers is released ("silence approves").
     *
     * @return array{no_show: int, expired: int, reschedules_lapsed: int, auto_released: int}
     */
    public function sweep(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $counts = ['no_show' => 0, 'expired' => 0, 'reschedules_lapsed' => 0, 'auto_released' => 0];

        // An any-time date is kept at 23:59 UTC: 14 hours later that day is over everywhere a brand may be.
        $noShows = Collaboration::query()
            ->where('status', Status::Confirmed->value)
            ->whereHas('slot', fn ($q) => $q->whereRaw("COALESCE(ends_at, starts_at + (CASE WHEN any_time THEN interval '14 hours' ELSE interval '6 hours' END)) < ?", [$now]))
            ->pluck('id');
        foreach ($noShows as $id) {
            $counts['no_show'] += (int) $this->system($id, [Status::Confirmed], Status::NoShow, 'no_show');
        }

        $stale = Collaboration::query()
            ->whereIn('status', [Status::Requested->value, Status::Waitlisted->value])
            ->whereHas('slot', fn ($q) => $q->where('starts_at', '<', $now))
            ->pluck('id');
        foreach ($stale as $id) {
            $counts['expired'] += (int) $this->system($id, [Status::Requested, Status::Waitlisted], Status::Expired, 'expired');
        }

        // A proposed date that has started can no longer be accepted: drop the proposal, the booking keeps its date.
        $lapsed = Collaboration::query()
            ->whereNotNull('proposed_slot_id')
            ->whereHas('proposedSlot', fn ($q) => $q->where('starts_at', '<', $now))
            ->pluck('id');
        foreach ($lapsed as $id) {
            DB::transaction(function () use ($id) {
                $c = Collaboration::query()->whereKey($id)->lockForUpdate()->first();
                if ($c?->proposed_slot_id === null) {
                    return;
                }
                $c->forceFill(['proposed_slot_id' => null, 'reschedule_by_user_id' => null, 'reschedule_at' => null])->save();
                $this->record($c, 'reschedule_lapsed', null, $c->status, $c->status);
            });
            $counts['reschedules_lapsed']++;
        }

        $silent = Collaboration::query()
            ->where('status', Status::Delivered->value)
            ->where('delivered_at', '<=', $now->copy()->subDays((int) config('collaboration.auto_release_days')))
            ->pluck('id');
        foreach ($silent as $id) {
            $counts['auto_released'] += (int) $this->system($id, [Status::Delivered], Status::Completed, 'auto_released', ['completed_at' => $now]);
        }

        return $counts;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /** @param list<Status> $from @param array<string, mixed> $set */
    private function system(int $id, array $from, Status $to, string $type, array $set = []): bool
    {
        return DB::transaction(function () use ($id, $from, $to, $type, $set) {
            $c = Collaboration::query()->whereKey($id)->lockForUpdate()->first();
            if (! $c || ! in_array($c->status, $from, true)) {
                return false;
            }
            $this->move($c, $to, $type, null, $set);

            return true;
        });
    }

    private function locked(Collaboration $collaboration, callable $fn): mixed
    {
        return DB::transaction(function () use ($collaboration, $fn) {
            $fresh = Collaboration::query()->whereKey($collaboration->id)->lockForUpdate()->firstOrFail();
            $fresh->load('slot', 'influencer', 'brand');

            return $fn($fresh);
        });
    }

    private function requireReceiver(Collaboration $c, User $actor): void
    {
        if ($actor->id !== $c->receiverUserId()) {
            throw CollaborationException::forbidden('receiver_only');
        }
    }

    /** @param list<Status> $allowed */
    private function requireState(Collaboration $c, array $allowed, string $action): void
    {
        if (! in_array($c->status, $allowed, true)) {
            throw CollaborationException::invalidTransition($c->status, $action);
        }
    }

    /**
     * @param  array<string, mixed>  $set
     * @param  array<string, mixed>  $payload
     */
    private function move(Collaboration $c, Status $to, string $type, ?User $actor, array $set = [], array $payload = []): Collaboration
    {
        $from = $c->status;
        $c->forceFill(array_merge(['status' => $to], $set))->save();
        $this->record($c, $type, $actor, $from, $to, $payload);

        return $c;
    }

    /** @param array<string, mixed> $payload */
    private function record(Collaboration $c, string $type, ?User $actor, ?Status $from, ?Status $to, array $payload = []): CollaborationEvent
    {
        $event = CollaborationEvent::query()->create([
            'collaboration_id' => $c->id,
            'type' => $type,
            'actor_user_id' => $actor?->id,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'payload' => $payload ?: null,
        ]);

        DB::afterCommit(fn () => event(new CollaborationTransitioned($c, $event)));

        return $event;
    }

    /** @return int|null the location to use, or null when the brand has none to pick */
    private function resolveLocation(Offer $offer, ?int $requested): ?int
    {
        $options = $offer->eligibleLocations();

        if ($requested !== null) {
            if (! $options->contains('id', $requested)) {
                throw CollaborationException::notBookable('location');
            }

            return $requested;
        }

        return match ($options->count()) {
            0 => null,
            1 => $options->first()->id,
            default => throw CollaborationException::missing('location'),
        };
    }

    private function tierAllows(?string $minTier, InfluencerProfile $creator): bool
    {
        if ($minTier === null) {
            return true;
        }
        return in_array($minTier, Reputation::STATUSES, true)
            ? Reputation::atLeast($this->tiers->tierFor($creator), $minTier)
            : $minTier === 'member';
    }
}
