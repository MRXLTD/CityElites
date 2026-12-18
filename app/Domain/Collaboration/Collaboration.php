<?php

namespace App\Domain\Collaboration;

use App\Models\BrandLocation;
use App\Models\BrandProfile;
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
    use \App\Models\Concerns\HasPublicCode;

    /** One C-code per collaboration: its booking, request and chat pages. */
    public function publicCodePrefix(): string
    {
        return 'C';
    }

    protected $table = 'collaborations';

    protected $guarded = [];

    protected $hidden = ['pass_token', 'pass_pin'];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'conversation_opened_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'pass_expires_at' => 'datetime',
            'brand_rates_creator' => 'boolean',
            'creator_rates_brand' => 'boolean',
            'brand_rated_at' => 'datetime',
            'creator_rated_at' => 'datetime',
            'reschedule_at' => 'datetime',
            'changes_requested_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'day_of_notified_at' => 'datetime',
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

    /** The time zone of the visit: its location's, else the brand's first location's. */
    public function timezone(): string
    {
        return (string) ($this->location?->timezone ?? $this->brand?->locations()->orderBy('id')->value('timezone') ?? 'UTC');
    }

    /** Whether the visit's date is today (or some days ahead) where it takes place. */
    public function isVisitDay(int $daysAhead = 0): bool
    {
        return $this->slot !== null && $this->slot->isOn(now($this->timezone())->addDays($daysAhead));
    }

    /**
     * Bookings whose date is today (or some days ahead) where they take place.
     * The day differs by place, so near candidates are checked one by one.
     *
     * @param  Builder<Collaboration>  $query
     */
    public function scopeVisitOn(Builder $query, int $daysAhead = 0): void
    {
        $ids = (clone $query)->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', [now()->addDays($daysAhead)->subHours(38), now()->addDays($daysAhead)->addHours(38)]))
            ->with('slot', 'location', 'brand')->get()
            ->filter(fn (self $c) => $c->isVisitDay($daysAhead))->modelKeys();

        $query->whereKey($ids);
    }

    /** Attendance (events): showing up is the whole job, so the brand's scan completes the booking. */
    public function isAttendance(): bool
    {
        return $this->offer?->collaboration_type === 'attendance';
    }

    /** Advertisement content needs the brand's sign-off and may be sent back (a review is the creator's call). */
    public function requiresContentApproval(): bool
    {
        return $this->offer?->collaboration_type === 'advertisement';
    }

    /**
     * What this user can do next. The API sends this list so clients never
     * re-derive business rules (the one place that decides is here).
     *
     * @return list<string> accept, decline, cancel, start_conversation, pass, check_in, deliver, approve, request_changes, reschedule, accept_reschedule, decline_reschedule, withdraw_reschedule, rate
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
        if (! $deciding && in_array($this->status, [Status::Requested, Status::Waitlisted, Status::Confirmed], true)) {
            $actions[] = 'cancel';
        }
        // The brand opens an undecided request's conversation (user decision 2026-12-18).
        if ($party === 'brand' && $this->conversation_opened_at === null && in_array($this->status, [Status::Requested, Status::Waitlisted], true)) {
            $actions[] = 'start_conversation';
        }
        if ($party === 'influencer' && $this->status === Status::Confirmed && $today) {
            $actions[] = 'pass';
        }
        if ($party === 'brand' && $this->status === Status::Confirmed && $today) {
            $actions[] = 'check_in';
        }
        if ($party === 'influencer' && $this->status === Status::CheckedIn) {
            $actions[] = 'deliver';
        }
        if ($party === 'brand' && $this->status === Status::Delivered) {
            $actions[] = 'approve';
            if ($this->requiresContentApproval()) {
                $actions[] = 'request_changes';
            }
        }
        if ($this->status === Status::Confirmed) {
            if ($this->proposed_slot_id === null) {
                $actions[] = 'reschedule';
            } elseif ((int) $this->reschedule_by_user_id === $user->id) {
                $actions[] = 'withdraw_reschedule';
            } else {
                array_push($actions, 'accept_reschedule', 'decline_reschedule');
            }
        }
        $ratedAt = $party === 'brand' ? $this->brand_rated_at : $this->creator_rated_at;
        if ($ratedAt === null && in_array($this->status, [Status::CheckedIn, Status::Delivered, Status::Completed], true)) {
            $actions[] = 'rate';
        }

        return $actions;
    }
}
