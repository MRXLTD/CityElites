<?php

namespace App\Domain\Collaboration;

use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Concerns\HasPublicCode;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The single source of truth for "where is this deal". Only
 * CollaborationMachine changes `status`; never write it from a controller.
 */
class Collaboration extends Model
{
    use HasPublicCode;

    /** One C-code per collaboration: its booking, request and chat pages. */
    public function publicCodePrefix(): string
    {
        return 'C';
    }

    protected $table = 'collaborations';

    /** Whoever makes a booking, it takes a copy of the terms with it. */
    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->terms ??= $c->offer ? Terms::of($c->offer) : null;
            $c->is_gift = ($c->terms['collaboration_type'] ?? null) === 'gift';
            $c->asked_at ??= now();
        });
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'delivered_at' => 'datetime',
            'ad_labelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'conversation_opened_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'brand_rates_creator' => 'boolean',
            'creator_rates_brand' => 'boolean',
            'brand_rated_at' => 'datetime',
            'creator_rated_at' => 'datetime',
            'reschedule_at' => 'datetime',
            'changes_requested_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'day_of_notified_at' => 'datetime',
            'terms' => 'array',
            'terms_proposed' => 'array',
            'terms_proposed_at' => 'datetime',
            'answer_by' => 'datetime',
            'deliver_by' => 'datetime',
            'deliver_reminded_at' => 'datetime',
            'deliver_overdue_at' => 'datetime',
            'arrival_asked_at' => 'datetime',
            'arrival_asked_creator_at' => 'datetime',
            'no_show_at' => 'datetime',
            'objected_at' => 'datetime',
            'rating_closes_at' => 'datetime',
            'ratings_closed_at' => 'datetime',
            'late_cancel' => 'boolean',
            'asked_at' => 'datetime',
            'walk_in' => 'boolean',
            'is_gift' => 'boolean',
            'gift_address' => 'encrypted:array',
            'gift_address_at' => 'datetime',
            'start_confirmed_at' => 'datetime',
            'gift_sent_at' => 'datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(OfferSlot::class, 'offer_slot_id');
    }

    public function influencer(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class, 'influencer_profile_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(BrandLocation::class, 'brand_location_id');
    }

    public function proposedSlot(): BelongsTo
    {
        return $this->belongsTo(OfferSlot::class, 'proposed_slot_id');
    }

    /** What the creator handed in, links and pictures, in their order. */
    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CollaborationEvent::class)->orderBy('id');
    }

    public function influencerUserId(): int
    {
        return (int) $this->influencer->user_id;
    }

    public function brandUserId(): int
    {
        return (int) $this->brand->user_id;
    }

    /** The party who must decide a pending request: the side that did not start it. */
    public function receiverUserId(): int
    {
        return $this->initiated_by === 'influencer' ? $this->brandUserId() : $this->influencerUserId();
    }

    public function isParty(User $user): bool
    {
        return $user->id === $this->influencerUserId() || $user->id === $this->brandUserId();
    }

    public function partyOf(User $user): ?string
    {
        return match ($user->id) {
            $this->influencerUserId() => 'influencer',
            $this->brandUserId() => 'brand',
            default => null,
        };
    }

    /** Creators with a higher status come first, in a brand's requests and on a waitlist (user decision 2026-12-25). @param Builder<Collaboration> $query */
    public function scopeHighestStatusFirst(Builder $query): void
    {
        $query->orderByDesc(InfluencerProfile::query()->select('status_rank')->whereColumn('influencer_profiles.id', 'collaborations.influencer_profile_id'));
    }

    /** The time zone of the visit: its location's, else the brand's first location's. */
    public function timezone(): string
    {
        return (string) ($this->location?->timezone ?? $this->brand?->locations()->orderBy('id')->value('timezone') ?? 'UTC');
    }

    /** Whether the visit's date is today (or some days ahead) where it takes place. */
    public function isVisitDay(int $daysAhead = 0): bool
    {
        return ! $this->is_gift && $this->slot !== null && $this->slot->isOn(now($this->timezone())->addDays($daysAhead));
    }

    /**
     * Bookings whose date is today (or some days ahead) where they take place.
     * The day differs by place, so near candidates are checked one by one.
     *
     * @param  Builder<Collaboration>  $query
     */
    public function scopeVisitOn(Builder $query, int $daysAhead = 0): void
    {
        $ids = (clone $query)->where('is_gift', false)->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', [now()->addDays($daysAhead)->subHours(38), now()->addDays($daysAhead)->addHours(38)]))
            ->with('slot', 'location', 'brand')->get()
            ->filter(fn (self $c) => $c->isVisitDay($daysAhead))->modelKeys();

        $query->whereKey($ids);
    }

    /** The day is here, and the time too when there is one (user decision 2026-12-30: that is what "Now" begins with). */
    public function hasBegun(): bool
    {
        if ($this->is_gift || $this->slot === null) {
            return false;
        }

        return $this->isVisitDay() ? $this->slot->any_time || $this->slot->starts_at->isPast() : $this->slot->starts_at->isPast();
    }

    /**
     * Where a booking stands that is going on, for the list "Now" of both
     * sides: `happening` (the visit), `arrival` (nobody was scanned),
     * `gift` (on its way), `delivery` (the content), `completed` (as long as
     * this side can still rate). Null for everything else.
     */
    public function stageFor(string $party): ?string
    {
        return match ($this->status) {
            Status::Confirmed => $this->is_gift ? 'gift' : (! $this->hasBegun() ? null : ($this->isVisitDay() ? 'happening' : 'arrival')),
            Status::CheckedIn => $this->isVisitDay() ? 'happening' : 'delivery',
            Status::Delivered => 'delivery',
            Status::Completed => $this->canStillBeRatedBy($party) ? 'completed' : null,
            default => null,
        };
    }

    private function canStillBeRatedBy(string $party): bool
    {
        return ! $this->is_gift && $this->{($party === 'brand' ? 'brand' : 'creator').'_rated_at'} === null
            && $this->ratings_closed_at === null && $this->rating_closes_at !== null && $this->rating_closes_at->isFuture();
    }

    /**
     * Those that are going on for this side, in the order of stageFor().
     *
     * @param  Builder<Collaboration>  $query
     */
    public function scopeGoingOn(Builder $query, string $party): void
    {
        $stages = (clone $query)->with('slot', 'location', 'brand')->where(fn (Builder $q) => $q
            ->whereIn('status', [Status::CheckedIn->value, Status::Delivered->value])
            ->orWhere(fn ($c) => $c->where('status', Status::Confirmed->value)->where(fn ($b) => $b->where('is_gift', true)->orWhereHas('slot', fn ($s) => $s->where('starts_at', '<', now()->addHours(38)))))
            ->orWhere(fn ($c) => $c->where('status', Status::Completed->value)->where('rating_closes_at', '>', now())))
            ->get()->mapWithKeys(fn (self $c) => [$c->id => $c->stageFor($party)])->filter();
        $order = ['happening', 'arrival', 'gift', 'delivery', 'completed'];
        $ids = $stages->sortBy(fn (string $stage) => array_search($stage, $order, true))->keys()->all();

        $query->whereKey($ids);
        if ($ids !== []) {
            $query->orderByRaw('array_position(array['.implode(',', array_map('intval', $ids)).']::bigint[], '.$query->getModel()->getTable().'.id::bigint)');
        }
    }

    /**
     * What was agreed: the booking's own copy, never the invitation as it is now.
     *
     * @return array<string, mixed>
     */
    public function agreed(): array
    {
        return $this->terms ?? ($this->offer ? Terms::of($this->offer) : []);
    }

    /** Attendance (events): showing up is the whole job, so the brand's scan completes the booking. */
    public function isAttendance(): bool
    {
        return ($this->agreed()['collaboration_type'] ?? null) === 'attendance';
    }

    /** Where somebody goes somewhere: everything but gifts. */
    public function scopeVisits(Builder $query): Builder
    {
        return $query->where('collaborations.is_gift', false);
    }

    /** How the gift reaches them: post, pickup or code; null for everything else. */
    public function giftBy(): ?string
    {
        return $this->is_gift ? (string) ($this->agreed()['gift_by'] ?? 'pickup') : null;
    }

    /** A gift by post, and the creator has yet to say where to. */
    public function awaitsAddress(): bool
    {
        return $this->status === Status::Confirmed && $this->giftBy() === 'post' && $this->gift_address_at === null;
    }

    /** ... and the brand has yet to send it. */
    public function awaitsPosting(): bool
    {
        return $this->status === Status::Confirmed && $this->giftBy() === 'post' && $this->gift_address_at !== null && $this->gift_sent_at === null;
    }

    /** Cancelling now would count as late: confirmed, and close to the visit. */
    public function wouldCancelLate(): bool
    {
        return $this->status === Status::Confirmed && ! $this->is_gift && $this->slot !== null
            && $this->slot->starts_at->lte(now()->addHours((int) config('collaboration.late_cancel_hours')));
    }

    /**
     * The visit's date is over and nobody was scanned: the question is whether the creator came. The
     * brand may answer from the end of that day on (user report 2026-12-31: a question without a
     * button), also before the sweep has asked it, which waits for a decent hour.
     */
    public function awaitsArrivalAnswer(): bool
    {
        return $this->status === Status::Confirmed && ! $this->is_gift
            && ($this->arrival_asked_at !== null || ($this->hasBegun() && ! $this->isVisitDay()));
    }

    /** With a brand that has no place of its own: nobody goes anywhere, no card is scanned. */
    public function isRemote(): bool
    {
        return ! $this->is_gift && (bool) $this->location?->remote;
    }

    /** The creator says on the day that it begins. */
    public function mayStart(): bool
    {
        return $this->status === Status::Confirmed && $this->isRemote() && $this->hasBegun() && ($this->isVisitDay() || $this->awaitsArrivalAnswer());
    }

    /** ... and the brand may confirm it or say that it did not happen, until there is content. */
    public function awaitsStartAnswer(): bool
    {
        return $this->status === Status::CheckedIn && $this->delivered_at === null && $this->start_confirmed_at === null && $this->isRemote();
    }

    /** A creator may object to a no-show the brand reported, for a few days and once. */
    public function mayObject(): bool
    {
        return $this->status === Status::NoShow && $this->objected_at === null && $this->no_show_at !== null
            && $this->no_show_at->gt(now()->subDays((int) config('collaboration.objection_days')));
    }

    /** This creator has visited on the same invitation before. */
    public function hasBeenBefore(): bool
    {
        return self::query()->where('offer_id', $this->offer_id)->where('influencer_profile_id', $this->influencer_profile_id)->where('id', '<', $this->id)
            ->whereIn('status', [Status::Completed->value, Status::NotDelivered->value, Status::CheckedIn->value, Status::Delivered->value])->exists();
    }

    /** Both have rated, or the time for it is over: the ratings are shown, and they count. */
    public function ratingsShown(): bool
    {
        return ($this->brand_rated_at !== null && $this->creator_rated_at !== null) || $this->ratings_closed_at !== null;
    }

    /**
     * Collaborations whose rating by this side counts.
     *
     * @param  Builder<Collaboration>  $query
     */
    public function scopeRatedBy(Builder $query, string $party): void
    {
        $query->whereNotNull("{$party}_rated_at")
            ->where(fn ($q) => $q->whereNotNull($party === 'brand' ? 'creator_rated_at' : 'brand_rated_at')->orWhereNotNull('ratings_closed_at'));
    }

    /**
     * What waits for this side to answer or do: the number on Bookings (user decision
     * 2026-12-26). The same rules as `availableActionsFor()`, without what is only
     * possible and not asked of anybody (cancelling, moving, rating, objecting).
     *
     * @param  Builder<Collaboration>  $query
     */
    public function scopeWaitingFor(Builder $query, User $user): void
    {
        $brand = $user->account_type === 'brand';
        $query->where(fn (Builder $q) => $q
            // A request or an invitation of the other side.
            ->where(fn ($r) => $r->where('status', Status::Requested->value)->where('initiated_by', $brand ? 'influencer' : 'brand'))
            // A gift by post: first the address, then the parcel.
            ->orWhere(fn ($r) => $r->where('status', Status::Confirmed->value)->where('is_gift', true)->whereRaw("terms->>'gift_by' = 'post'")
                ->when($brand, fn ($b) => $b->whereNotNull('gift_address_at')->whereNull('gift_sent_at'), fn ($c) => $c->whereNull('gift_address_at')))
            // Nobody was scanned: did the creator come?
            ->orWhere(fn ($r) => $r->where('status', Status::Confirmed->value)->whereNotNull('arrival_asked_at')->whereNotNull($brand ? 'arrival_asked_at' : 'arrival_asked_creator_at'))
            // The other side proposes another time.
            ->orWhere(fn ($r) => $r->where('status', Status::Confirmed->value)->whereNull('arrival_asked_at')->whereNotNull('proposed_slot_id')->where('reschedule_by_user_id', '!=', $user->id))
            ->when($brand, fn ($b) => $b
                // Content to look at, or overdue.
                ->orWhere('status', Status::Delivered->value)
                // Begun by the creator, without a place: is that right?
                ->orWhere(fn ($r) => $r->where('status', Status::CheckedIn->value)->where('is_gift', false)->whereNull('start_confirmed_at')->whereNull('delivered_at')->whereHas('location', fn ($l) => $l->where('remote', true)))
                ->orWhere(fn ($r) => $r->where('status', Status::CheckedIn->value)->whereNotNull('deliver_overdue_at')))
            ->when(! $brand, fn ($c) => $c
                // Content to deliver, changed terms to answer.
                ->orWhere('status', Status::CheckedIn->value)
                ->orWhere(fn ($r) => $r->where('status', Status::Confirmed->value)->whereNotNull('terms_proposed'))));
    }

    /** Advertisement content needs the brand's sign-off and may be sent back (a review is the creator's call). */
    public function requiresContentApproval(): bool
    {
        return ($this->agreed()['collaboration_type'] ?? null) === 'advertisement';
    }

    /**
     * What this user can do next. The API sends this list so clients never
     * re-derive business rules (the one place that decides is here).
     *
     * @return list<string> accept, decline, cancel, start_conversation, pass, check_in, give_address, gift_sent, received, complete, arrived, not_arrived, object, deliver, approve, request_changes, extend_delivery, close_undelivered, accept_terms, keep_terms, reschedule, accept_reschedule, decline_reschedule, withdraw_reschedule, rate
     */
    public function availableActionsFor(User $user): array
    {
        $party = $this->partyOf($user);
        if ($party === null) {
            return [];
        }

        $actions = [];
        $today = $this->status === Status::Confirmed && $this->isVisitDay();

        if ($user->id === $this->receiverUserId() && $this->status === Status::Requested) {
            array_push($actions, 'accept', 'decline');
        } elseif ($user->id === $this->receiverUserId() && $this->status === Status::Waitlisted) {
            $actions[] = 'decline';
        }
        // The receiver of an undecided request has Decline; Cancel is the requester's way to withdraw.
        $deciding = $user->id === $this->receiverUserId() && in_array($this->status, [Status::Requested, Status::Waitlisted], true);
        $asked = $this->awaitsArrivalAnswer();
        $posted = $this->is_gift && $this->gift_sent_at !== null;
        if (! $asked && ! $deciding && ! $posted && in_array($this->status, [Status::Requested, Status::Waitlisted, Status::Confirmed], true)) {
            $actions[] = 'cancel';
        }
        // The brand opens an undecided request's conversation (user decision 2026-12-18).
        if ($party === 'brand' && $this->conversation_opened_at === null && in_array($this->status, [Status::Requested, Status::Waitlisted], true)) {
            $actions[] = 'start_conversation';
        }
        if ($party === 'influencer' && $this->mayStart()) {
            $actions[] = 'start';
        }
        if ($party === 'influencer' && $this->status === Status::Confirmed && $today && ! $this->isRemote()) {
            $actions[] = 'pass';
        }
        if ($party === 'brand' && $this->status === Status::Confirmed && $today && ! $this->isRemote()) {
            $actions[] = 'check_in';
        }
        if ($party === 'influencer' && $this->status === Status::Confirmed && $this->is_gift) {
            if ($this->giftBy() === 'post' && ! $posted) {
                $actions[] = 'give_address';
            }
            if (! $this->awaitsAddress()) {
                $actions[] = 'received';
            }
        }
        if ($party === 'brand' && $this->awaitsPosting()) {
            $actions[] = 'gift_sent';
        }
        // From the check-in on, before, during or after the delivery (user decision 2026-12-30).
        if ($party === 'brand' && in_array($this->status, [Status::CheckedIn, Status::Delivered], true)) {
            $actions[] = 'complete';
        }
        // Nobody was scanned: the brand says whether the creator came; after some days of silence the creator may too.
        if (($asked && ($party === 'brand' || $this->arrival_asked_creator_at !== null)) || ($party === 'brand' && $this->awaitsStartAnswer())) {
            array_push($actions, 'arrived', 'not_arrived');
        }
        if ($party === 'influencer' && $this->mayObject()) {
            $actions[] = 'object';
        }
        if ($party === 'influencer' && $this->status === Status::CheckedIn) {
            $actions[] = 'deliver';
        }
        if ($party === 'brand' && $this->status === Status::Delivered) {
            // For iPhone builds before 0.20.0, which know no `complete`.
            if ($this->requiresContentApproval()) {
                $actions[] = 'approve';
            }
            $actions[] = 'request_changes';
        }
        if ($party === 'brand' && $this->status === Status::CheckedIn && $this->deliver_overdue_at !== null) {
            array_push($actions, 'extend_delivery', 'close_undelivered');
        }
        if ($party === 'influencer' && $this->terms_proposed !== null && in_array($this->status, [Status::Confirmed, Status::CheckedIn], true)) {
            array_push($actions, 'accept_terms', 'keep_terms');
        }
        if ($this->status === Status::Confirmed && ! $asked && ! $this->is_gift) {
            if ($this->proposed_slot_id === null) {
                $actions[] = 'reschedule';
            } elseif ((int) $this->reschedule_by_user_id === $user->id) {
                $actions[] = 'withdraw_reschedule';
            } else {
                array_push($actions, 'accept_reschedule', 'decline_reschedule');
            }
        }
        $ratedAt = $party === 'brand' ? $this->brand_rated_at : $this->creator_rated_at;
        // Once it is completed, for 7 days (user decision 2026-12-30). A gift is not rated.
        if ($ratedAt === null && ! $this->ratingsShown() && ! $this->is_gift && $this->status === Status::Completed && ($this->rating_closes_at === null || $this->rating_closes_at->isFuture())) {
            $actions[] = 'rate';
        }

        return $actions;
    }
}
