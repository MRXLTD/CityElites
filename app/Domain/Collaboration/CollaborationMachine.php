<?php

namespace App\Domain\Collaboration;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Team\Acting;
use App\Domain\Trust\Blocks;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use App\Services\CampaignEligibilityService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
 *   exits: declined, expired, cancelled, no_show, not_delivered   (waitlisted sits beside requested)
 *   disputed: a creator objects to a no-show; an admin settles it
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
        // Neither learns that it is a block.
        if (Blocks::between($creator->user_id, $campaign->brandProfile?->user_id)) {
            throw CollaborationException::notBookable('campaign_inactive');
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

        // Worked out afresh: it decides who may ask, how many they may bring and whether they are booked at once.
        $standing = $this->tiers->tierFor($creator);
        $maxParty = (int) $slot->party_size_max + $offer->guestsFor($standing) - (int) $offer->guests_allowed;
        if ($partySize < 1 || $partySize > max(1, $maxParty)) {
            throw CollaborationException::notBookable('party_size');
        }

        $inputs = $this->eligibility->inputsFor($creator);
        $eligible = $this->eligibility->isEligible($campaign, $offer, $inputs);
        if ($initiatedBy === 'influencer' && ! $this->eligibility->mayRequest($campaign, $offer, $inputs)) {
            throw CollaborationException::notEligible($this->eligibility->explain($campaign, $offer, $inputs));
        }
        // Higher statuses first; a brand may invite whom it likes at any time.
        if ($initiatedBy === 'influencer' && ! $slot->tonight && ($opens = EarlyAccess::opensAt($offer, $standing)) !== null) {
            throw CollaborationException::notOpenYet($opens);
        }

        // Someone who has been there asks again only if the brand allows it, and for another date (user decision 2026-12-25).
        $before = Collaboration::query()->where('offer_id', $offer->id)->where('influencer_profile_id', $creator->id)
            ->whereIn('status', [Status::Completed->value, Status::NotDelivered->value])->get(['offer_slot_id']);
        if ($initiatedBy === 'influencer' && $before->isNotEmpty()) {
            if (! $offer->repeat_allowed) {
                throw CollaborationException::notBookable('already_been');
            }
            if ($before->contains('offer_slot_id', $slot->id)) {
                throw CollaborationException::notBookable('same_date');
            }
        }

        // A place for tonight is at one location, whatever was chosen.
        $location = $this->resolveLocation($offer, $slot->brand_location_id ?? $locationId);

        try {
            $collaboration = DB::transaction(function () use ($creator, $offer, $slot, $note, $partySize, $initiatedBy, $actor, $eligible, $location, $campaign, $standing) {
                $lockedSlot = $slot ? OfferSlot::query()->whereKey($slot->id)->lockForUpdate()->first() : null;
                $full = $lockedSlot?->isFull() ?? false;
                // A waitlist place is something a creator asks for; a creator cannot accept one, so a brand cannot invite into a full date.
                if ($full && $initiatedBy === 'brand') {
                    throw CollaborationException::slotFull();
                }

                // Beyond what the brand's plan includes a creator asks, as for any other date.
                $instant = $initiatedBy === 'influencer'
                    && $eligible
                    && $lockedSlot?->instant_book
                    && ($lockedSlot->tonight || Plans::hasInstantBook($campaign->brandProfile))
                    && Plans::allows($campaign->brandProfile, Feature::Bookings)
                    && ! $full
                    && ($lockedSlot->instant_min_tier === null || Reputation::atLeast($standing, $lockedSlot->instant_min_tier));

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
                    'terms' => Terms::of($offer, $standing),
                    'answer_by' => $status === Status::Requested && $initiatedBy === 'influencer' ? $this->answerBy($lockedSlot) : null,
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
            // A creator who says yes to a brand's invitation is never refused for its plan.
            if ($c->initiated_by !== 'brand') {
                Plans::require($c->brand, Feature::Bookings);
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
            if ($c->awaitsArrivalAnswer()) {
                throw CollaborationException::notBookable('visit_over');
            }

            $wasHolding = $c->status->holdsCapacity();
            $late = $c->wouldCancelLate();

            $moved = $this->move($c, Status::Cancelled, 'cancelled', $actor, [
                'cancelled_at' => now(),
                'cancelled_by' => $party,
                'cancel_reason' => $reason,
                'late_cancel' => $late,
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
            $this->requireState($c, [Status::Confirmed, Status::NoShow, Status::Disputed], 'mark attended');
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
    public function adminRate(Collaboration $collaboration, User $admin, ?int $brandStars, ?int $creatorStars, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $brandStars, $creatorStars, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::Delivered, Status::Completed], 'change the ratings of');
            $wasRevealed = $c->ratingsShown();
            foreach (['brand' => $brandStars, 'creator' => $creatorStars] as $by => $stars) {
                if ($stars === null) {
                    $c->forceFill(["{$by}_stars" => null, "{$by}_comment" => null, "{$by}_rated_at" => null, $by === 'brand' ? 'brand_rates_creator' : 'creator_rates_brand' => null]);
                } elseif ($stars !== $c->{"{$by}_stars"}) {
                    $c->forceFill(['updated_at' => now()] + $this->ratingBy($by, $stars, $c->{"{$by}_comment"}));
                }
            }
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

    /** The highest status on the waitlist, and among them who has waited longest, becomes a normal request (user decision 2026-12-25). */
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
                ->highestStatusFirst()
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            return $next ? $this->move($next, Status::Requested, 'promoted', null, ['answer_by' => $this->answerBy($slot), 'answer_reminders' => 0]) : null;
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
            ...($attendance
                ? ['completed_at' => now(), 'rating_closes_at' => now()->addDays((int) config('collaboration.rating_days'))]
                : ['deliver_by' => now()->addDays((int) ($c->agreed()['deliver_days'] ?? 14))]),
            'arrival_asked_at' => null,
            'arrival_asked_creator_at' => null,
            'no_show_at' => null,
            'pass_token' => null,
            'pass_pin' => null,
            'pass_expires_at' => null,
        ], ['method' => $method] + $payload);
    }

    // ------------------------------------------------------------------
    // Delivery
    /**
     * Blind mutual rating: one to five stars and, if they like, a comment, once
     * each from the delivery on (an event: from the check-in). Neither side sees
     * the other's until both are in or the 14 days are over (user decisions 2026-12-25).
     */
    public function rate(Collaboration $collaboration, User $actor, int $stars, ?string $comment = null): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $stars, $comment) {
            $party = $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            $this->requireState($c, [Status::Delivered, Status::Completed], 'rate');
            $by = $party === 'brand' ? 'brand' : 'creator';
            if ($c->{"{$by}_rated_at"} !== null) {
                throw CollaborationException::alreadyRated();
            }
            if ($c->ratings_closed_at !== null || ($c->rating_closes_at !== null && $c->rating_closes_at->isPast())) {
                throw CollaborationException::ratingClosed();
            }
            $c->forceFill($this->ratingBy($by, $stars, $comment))->save();
            $this->record($c, 'rated', $actor, $c->status, $c->status);
            if ($c->brand_rated_at !== null && $c->creator_rated_at !== null) {
                $this->record($c, 'ratings_revealed', null, $c->status, $c->status);
            }

            return $c;
        });
    }

    /** Four stars and more are a positive rating: what a status counts. @return array<string, mixed> */
    private function ratingBy(string $by, int $stars, ?string $comment): array
    {
        $stars = max(1, min(5, $stars));

        return [
            "{$by}_stars" => $stars,
            "{$by}_comment" => blank($comment) ? null : trim((string) $comment),
            "{$by}_rated_at" => now(),
            $by === 'brand' ? 'brand_rates_creator' : 'creator_rates_brand' => $stars >= Reputation::POSITIVE_STARS,
        ];
    }

    // ------------------------------------------------------------------
    // Terms, deadlines and visits nobody scanned
    // ------------------------------------------------------------------

    /**
     * The brand edited the invitation: undecided requests go on under the new
     * terms, everyone booked is asked and keeps the old ones until they agree.
     */
    public function termsChanged(Offer $offer, User $actor): void
    {
        $offer->load('campaign');
        $open = Collaboration::query()->where('offer_id', $offer->id)
            ->whereIn('status', [Status::Requested->value, Status::Waitlisted->value, Status::Confirmed->value, Status::CheckedIn->value])->pluck('id');
        foreach ($open as $id) {
            DB::transaction(function () use ($id, $offer, $actor) {
                $c = Collaboration::query()->whereKey($id)->with('influencer')->lockForUpdate()->first();
                if (! $c || ! in_array($c->status, [Status::Requested, Status::Waitlisted, Status::Confirmed, Status::CheckedIn], true)) {
                    return;
                }
                // What their status gave them when they asked stays theirs.
                $standing = Reputation::STATUSES[max((int) $c->influencer->status_rank, Reputation::rank((string) ($c->agreed()['extra']['status'] ?? 'member')))];
                $new = Terms::of($offer, $standing);
                $changed = Terms::changed($c->agreed(), $new);
                if (! $changed) {
                    // Changed back to what was agreed: nothing left to ask.
                    if ($c->terms_proposed !== null) {
                        $c->forceFill(['terms_proposed' => null, 'terms_proposed_at' => null])->save();
                    }

                    return;
                }
                if (in_array($c->status, [Status::Requested, Status::Waitlisted], true)) {
                    $c->forceFill(['terms' => $new])->save();
                    $this->record($c, 'terms_updated', $actor, $c->status, $c->status, ['changed' => $changed]);

                    return;
                }
                if ($c->terms_proposed == $new) {
                    return;
                }
                $c->forceFill(['terms_proposed' => $new, 'terms_proposed_at' => now()])->save();
                $this->record($c, 'terms_proposed', $actor, $c->status, $c->status, ['changed' => $changed]);
            });
        }
    }

    /** The creator agrees to the changed terms, or keeps what was agreed. */
    public function answerTerms(Collaboration $collaboration, User $actor, bool $accept): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $accept) {
            if ($actor->id !== $c->influencerUserId()) {
                throw CollaborationException::forbidden('creator_only');
            }
            $this->requireState($c, [Status::Confirmed, Status::CheckedIn], 'answer new terms for');
            if ($c->terms_proposed === null) {
                throw CollaborationException::invalidTransition($c->status, 'answer new terms for');
            }
            $set = ['terms_proposed' => null, 'terms_proposed_at' => null];
            if ($accept) {
                $set['terms'] = $c->terms_proposed;
                // The party never grows beyond what is allowed now.
                $set['party_size'] = min((int) $c->party_size, (int) $c->terms_proposed['guests_allowed'] + 1);
            }
            $c->forceFill($set)->save();
            $this->record($c, $accept ? 'terms_accepted' : 'terms_kept', $actor, $c->status, $c->status);

            return $c;
        });
    }

    /** Nobody was scanned: the brand, or after its silence the creator, says whether they came. */
    public function answerArrival(Collaboration $collaboration, User $actor, bool $came): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $came) {
            $party = $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            if (! $c->awaitsArrivalAnswer() || ($party === 'influencer' && $c->arrival_asked_creator_at === null)) {
                throw CollaborationException::invalidTransition($c->status, 'answer for');
            }

            return $came
                ? $this->arrive($c, $actor, 'answer', ['by' => $party])
                // The creator's own word needs no objection.
                : $this->move($c, Status::NoShow, 'no_show', $actor, ['no_show_at' => $party === 'brand' ? now() : null, 'arrival_asked_at' => null, 'arrival_asked_creator_at' => null], ['by' => $party]);
        });
    }

    /** The creator says they were there after all: an admin settles it. */
    public function object(Collaboration $collaboration, User $actor, string $note): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $note) {
            if ($actor->id !== $c->influencerUserId()) {
                throw CollaborationException::forbidden('creator_only');
            }
            $this->requireState($c, [Status::NoShow], 'object to');
            if (! $c->mayObject()) {
                throw CollaborationException::objectionClosed();
            }
            if (Collaboration::query()->where('offer_id', $c->offer_id)->where('influencer_profile_id', $c->influencer_profile_id)
                ->whereIn('status', Status::activeValues())->exists()) {
                throw CollaborationException::alreadyRequested();
            }

            return $this->move($c, Status::Disputed, 'disputed', $actor, ['objected_at' => now(), 'objection_note' => $note], ['note' => $note]);
        });
    }

    /** Admin: the objection does not hold, the no-show stands for good. */
    public function adminNoShow(Collaboration $collaboration, User $admin, string $reason): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($admin, $reason) {
            $this->requireAdmin($admin);
            $this->requireState($c, [Status::Disputed], 'confirm the no-show of');

            return $this->move($c, Status::NoShow, 'no_show', $admin, [], ['by' => 'admin', 'reason' => $reason]);
        });
    }

    /** The deadline has passed and the brand gives more time. */
    public function extendDelivery(Collaboration $collaboration, User $actor, int $days): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $days) {
            $this->requireOverdue($c, $actor);
            $by = now()->addDays($days);
            $c->forceFill(['deliver_by' => $by, 'deliver_overdue_at' => null, 'deliver_reminded_at' => null])->save();
            $this->record($c, 'delivery_extended', $actor, $c->status, $c->status, ['days' => $days, 'deliver_by' => $by->toIso8601String()]);

            return $c;
        });
    }

    /** ... or closes the booking as not delivered. */
    public function closeUndelivered(Collaboration $collaboration, User $actor): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor) {
            $this->requireOverdue($c, $actor);

            return $this->move($c, Status::NotDelivered, 'not_delivered', $actor, ['terms_proposed' => null]);
        });
    }

    private function requireOverdue(Collaboration $c, User $actor): void
    {
        if ($actor->id !== $c->brandUserId()) {
            throw CollaborationException::forbidden('brand_only');
        }
        $this->requireState($c, [Status::CheckedIn], 'close');
        if ($c->deliver_overdue_at === null) {
            throw CollaborationException::invalidTransition($c->status, 'close');
        }
    }

    /** 72 hours to answer a request, less when the date is closer. */
    private function answerBy(?OfferSlot $slot): CarbonInterface
    {
        $by = now()->addHours((int) config('collaboration.answer_hours'));

        return $slot && $slot->starts_at->lt($by) ? $slot->starts_at->copy() : $by;
    }

    /** Either side proposes another date (slot) of the same invitation; the other decides. */
    public function proposeReschedule(Collaboration $collaboration, User $actor, int $slotId): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $slotId) {
            $c->partyOf($actor) ?? throw CollaborationException::forbidden();
            $this->requireState($c, [Status::Confirmed], 'reschedule');
            if ($c->awaitsArrivalAnswer()) {
                throw CollaborationException::notBookable('visit_over');
            }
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

    /**
     * The creator hands in up to ten links, the pictures they uploaded before
     * (`addPicture`) and a note. Handing in again replaces the links; pictures
     * stay until the creator takes them out.
     *
     * @param  list<string>  $links
     * @param  bool  $labelled  the creator says the content is marked as an ad (older apps don't ask)
     */
    public function deliver(Collaboration $collaboration, User $actor, array $links = [], ?string $note = null, bool $labelled = false): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $links, $note, $labelled) {
            $this->requireDelivering($c, $actor);
            $links = array_values(array_unique(array_filter(array_map('trim', $links))));
            $url = $links[0] ?? null;

            if ($links === [] && blank($note) && ! $c->deliveryItems()->where('kind', 'picture')->exists()) {
                throw CollaborationException::missing('proof');
            }
            $c->deliveryItems()->where('kind', 'link')->delete();
            foreach (array_slice($links, 0, DeliveryItem::MAX) as $link) {
                $c->deliveryItems()->create(['kind' => 'link', 'url' => $link, 'sent_at' => now()]);
            }
            $c->deliveryItems()->where('kind', 'picture')->whereNull('sent_at')->update(['sent_at' => now()]);

            $resubmitted = $c->changes_requested_at !== null;

            return $this->move($c, Status::Delivered, 'delivered', $actor, [
                'delivered_at' => now(),
                'delivery_url' => $url,
                'delivery_note' => $note,
                'ad_labelled_at' => $labelled ? now() : null,
                'delivery_rounds' => (int) $c->delivery_rounds + 1,
                'deliver_reminded_at' => null,
                'deliver_overdue_at' => null,
                'terms_proposed' => null,
                // Rating opens with the first delivery (user decision 2026-12-25).
                'rating_closes_at' => $c->rating_closes_at ?? now()->addDays((int) config('collaboration.rating_days')),
            ], $resubmitted ? ['resubmitted' => true] : []);
        });
    }

    /** A picture for the delivery, kept until it is handed in. `$path`: already on the private disk. */
    public function addPicture(Collaboration $collaboration, User $actor, string $path): DeliveryItem
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $path) {
            $this->requireDelivering($c, $actor);
            if ($c->deliveryItems()->where('kind', 'picture')->count() >= DeliveryItem::MAX) {
                throw CollaborationException::tooManyPictures();
            }

            return $c->deliveryItems()->create(['kind' => 'picture', 'path' => $path]);
        });
    }

    /** ... and taken out again, also one the brand sent back. */
    public function removePicture(Collaboration $collaboration, User $actor, int $itemId): void
    {
        $this->locked($collaboration, function (Collaboration $c) use ($actor, $itemId) {
            $this->requireDelivering($c, $actor);
            $c->deliveryItems()->where('kind', 'picture')->findOrFail($itemId)->delete();

            return $c;
        });
    }

    private function requireDelivering(Collaboration $c, User $actor): void
    {
        if ($actor->id !== $c->influencerUserId()) {
            throw CollaborationException::forbidden('creator_only');
        }
        $this->requireState($c, [Status::CheckedIn], 'deliver');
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
     * The brand sends the delivery back: an advertisement with what to change,
     * a review only because something agreed is missing (the opinion stays the
     * creator's). The booking returns to checked_in so the creator can resubmit.
     */
    public function requestChanges(Collaboration $collaboration, User $actor, string $note): Collaboration
    {
        return $this->locked($collaboration, function (Collaboration $c) use ($actor, $note) {
            if ($actor->id !== $c->brandUserId()) {
                throw CollaborationException::forbidden('brand_only');
            }
            $this->requireState($c, [Status::Delivered], 'request changes for');
            return $this->move($c, Status::CheckedIn, 'changes_requested', $actor, [
                'changes_note' => $note,
                'changes_requested_at' => now(),
                // At least three days for it, whatever is left of the deadline.
                'deliver_by' => max($c->deliver_by ?? now(), now()->addDays(3)),
                'deliver_reminded_at' => null,
            ], ['note' => $note]);
        });
    }

    // ------------------------------------------------------------------
    // Scheduled housekeeping
    // ------------------------------------------------------------------

    /**
     * Run hourly. After a visit nobody scanned the brand is asked, then the
     * creator, and at last the booking closes; unanswered requests are reminded
     * and expire; late content is reminded and handed to the brand to decide;
     * delivered work nobody answers is released; ratings close.
     *
     * @return array{asked_brand: int, asked_creator: int, unresolved: int, reminded: int, expired: int, reschedules_lapsed: int, delivery_reminded: int, delivery_overdue: int, auto_released: int, ratings_closed: int}
     */
    public function sweep(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $counts = ['asked_brand' => 0, 'asked_creator' => 0, 'unresolved' => 0, 'reminded' => 0, 'expired' => 0, 'reschedules_lapsed' => 0, 'delivery_reminded' => 0, 'delivery_overdue' => 0, 'auto_released' => 0, 'ratings_closed' => 0];
        $each = function (string $count, Builder $query, callable $do) use (&$counts): void {
            foreach ($query->pluck('id') as $id) {
                $counts[$count] += (int) DB::transaction(function () use ($id, $do) {
                    $c = Collaboration::query()->whereKey($id)->lockForUpdate()->first();

                    return $c !== null && $do($c) !== false;
                });
            }
        };

        // The day after (user decision 2026-12-25). An any-time date is kept at 23:59 UTC: 14 hours later that day is over everywhere a brand may be.
        $each('asked_brand', Collaboration::query()->where('status', Status::Confirmed->value)->whereNull('arrival_asked_at')
            ->whereHas('slot', fn ($q) => $q->whereRaw("COALESCE(ends_at, starts_at) + (CASE WHEN any_time THEN interval '14 hours' ELSE interval '12 hours' END) < ?", [$now])), function (Collaboration $c) use ($now) {
                if ($c->status !== Status::Confirmed || $c->arrival_asked_at !== null) {
                    return false;
                }
                $c->forceFill(['arrival_asked_at' => $now])->save();
                $this->record($c, 'arrival_asked', null, $c->status, $c->status, ['of' => 'brand']);
            });
        $each('asked_creator', Collaboration::query()->where('status', Status::Confirmed->value)->whereNull('arrival_asked_creator_at')
            ->where('arrival_asked_at', '<=', $now->copy()->subDays((int) config('collaboration.arrival_brand_days'))), function (Collaboration $c) use ($now) {
                if (! $c->awaitsArrivalAnswer() || $c->arrival_asked_creator_at !== null) {
                    return false;
                }
                $c->forceFill(['arrival_asked_creator_at' => $now])->save();
                $this->record($c, 'arrival_asked', null, $c->status, $c->status, ['of' => 'creator']);
            });
        $silentVisits = Collaboration::query()->where('status', Status::Confirmed->value)
            ->where('arrival_asked_creator_at', '<=', $now->copy()->subDays((int) config('collaboration.arrival_creator_days')))->pluck('id');
        foreach ($silentVisits as $id) {
            $counts['unresolved'] += (int) $this->system($id, [Status::Confirmed], Status::Expired, 'unresolved');
        }

        $hours = array_values((array) config('collaboration.answer_reminder_hours'));
        foreach ($hours as $n => $after) {
            $each('reminded', Collaboration::query()->where('status', Status::Requested->value)->where('answer_reminders', $n)
                ->whereNotNull('answer_by')->where('answer_by', '>', $now)
                ->where('answer_by', '<=', $now->copy()->addHours((int) config('collaboration.answer_hours') - $after)), function (Collaboration $c) use ($n) {
                    if ($c->status !== Status::Requested || (int) $c->answer_reminders !== $n) {
                        return false;
                    }
                    $c->forceFill(['answer_reminders' => $n + 1])->save();
                    $this->record($c, 'answer_reminder', null, $c->status, $c->status);
                });
        }

        $stale = Collaboration::query()
            ->whereIn('status', [Status::Requested->value, Status::Waitlisted->value])
            ->where(fn ($q) => $q->whereHas('slot', fn ($s) => $s->where('starts_at', '<', $now))
                ->orWhere(fn ($w) => $w->where('status', Status::Requested->value)->where('answer_by', '<=', $now)))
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

        // Content: a reminder the day before the deadline, then it is the brand's turn.
        $each('delivery_reminded', Collaboration::query()->where('status', Status::CheckedIn->value)->whereNull('deliver_reminded_at')
            ->where('deliver_by', '>', $now)->where('deliver_by', '<=', $now->copy()->addDay()), function (Collaboration $c) use ($now) {
                if ($c->status !== Status::CheckedIn || $c->deliver_reminded_at !== null) {
                    return false;
                }
                $c->forceFill(['deliver_reminded_at' => $now])->save();
                $this->record($c, 'delivery_reminder', null, $c->status, $c->status);
            });
        $each('delivery_overdue', Collaboration::query()->where('status', Status::CheckedIn->value)->whereNull('deliver_overdue_at')
            ->where('deliver_by', '<=', $now), function (Collaboration $c) use ($now) {
                if ($c->status !== Status::CheckedIn || $c->deliver_overdue_at !== null) {
                    return false;
                }
                $c->forceFill(['deliver_overdue_at' => $now])->save();
                $this->record($c, 'delivery_overdue', null, $c->status, $c->status);
            });

        $waiting = Collaboration::query()->with('offer')->where('status', Status::Delivered->value)
            ->where('delivered_at', '<=', $now->copy()->subDays(min((int) config('collaboration.auto_release_days'), (int) config('collaboration.review_release_days'))))->get();
        foreach ($waiting as $c) {
            $days = (int) config($c->requiresContentApproval() ? 'collaboration.auto_release_days' : 'collaboration.review_release_days');
            if ($c->delivered_at->lte($now->copy()->subDays($days))) {
                $counts['auto_released'] += (int) $this->system($c->id, [Status::Delivered], Status::Completed, 'auto_released', ['completed_at' => $now]);
            }
        }

        // After 14 days a rating counts and is shown, also when the other side never gave one.
        $each('ratings_closed', Collaboration::query()->whereIn('status', [Status::Delivered->value, Status::Completed->value])->whereNull('ratings_closed_at')
            ->where('rating_closes_at', '<=', $now)->where(fn ($q) => $q->whereNull('brand_rated_at')->orWhereNull('creator_rated_at')), function (Collaboration $c) use ($now) {
                if ($c->ratings_closed_at !== null) {
                    return false;
                }
                $c->forceFill(['ratings_closed_at' => $now])->save();
                if ($c->brand_rated_at !== null || $c->creator_rated_at !== null) {
                    $this->record($c, 'ratings_revealed', null, $c->status, $c->status, ['closed' => true]);
                }
            });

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
            // Who of the brand's team did it: only the team and our admins see that.
            'person_name' => $actor && Acting::now()?->account->is($actor) ? Acting::personName() : null,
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
}
