<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Application extends Model
{
    protected $fillable = [
        'influencer_profile_id',
        'campaign_id',
        'offer_id',
        'offer_location_id',
        'proposed_visit_date',
        'message',
        'status',
        'initiated_by',
    ];

    /**
     * The date picked (range-offer self-apply) or suggested (proactive
     * invite) at application/invite time — see Visit::
     * autoScheduleIfDateKnown(). Null for a self-apply to a specific-date
     * offer, since there's nothing to pick.
     */
    protected function casts(): array
    {
        return [
            'proposed_visit_date' => 'date',
        ];
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function offerLocation(): BelongsTo
    {
        return $this->belongsTo(BrandLocation::class, 'offer_location_id');
    }

    public function visit(): HasOne
    {
        return $this->hasOne(Visit::class);
    }

    /**
     * At most one — created only via Conversation::findOrCreateForApplication()
     * when this application is accepted or the receiving party explicitly
     * chooses Chat. Nullable/1:1 (conversations.application_id is nullable
     * + unique, see the restructure migration) rather than always present.
     */
    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    /**
     * "Completed" — the single shared definition of this predicate, used
     * both as a query scope (InfluencerProfile/BrandProfile's stat
     * methods) and via isCompleted() (BrandApplicationController/Admin\
     * ApplicationController's display_status derivation) — same "one
     * definition, not two copies that can drift" reasoning already
     * established for CampaignEligibilityService elsewhere in this app.
     * Previously a date-based guess (accepted + offer's visit_window_end
     * passed); now a real stored fact — the Visit's own completed_at, set
     * only by an actual QR scan or PIN match (VisitController::complete()),
     * or an explicit admin override. No accepted-but-no-Visit application
     * is ever "completed" under this definition, by design.
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'accepted')
            ->whereHas('visit', fn (Builder $visitQuery) => $visitQuery->whereNotNull('completed_at'));
    }

    /**
     * Every application that actually counts against an Offer/Campaign's
     * slot capacity (see Offer::remainingSlots()/Campaign::remainingSlots()
     * below) — accepted, regardless of what happens afterward. A rejected
     * or still-pending application never held a slot.
     */
    public function scopeAccepted(Builder $query): Builder
    {
        return $query->where('status', 'accepted');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'accepted'
            && $this->visit?->completed_at !== null;
    }

    /**
     * Still pending, but the offer's last visit day has passed — the
     * derived "Expired" status. Never written back to the DB. Also the
     * accept-time gate in every updateStatus(): accepting an expired
     * application would auto-schedule a visit in the past, which
     * visits:flag-no-shows would then flag the very next night.
     */
    public function isExpired(): bool
    {
        return $this->status === 'pending'
            && $this->offer !== null
            && ! $this->offer->isBookable();
    }

    /**
     * Flip a pending application to accepted, enforcing capacity under a
     * row lock on its campaign so two simultaneous accepts can't both see
     * "1 slot left" (the campaign row covers both capacity modes — every
     * offer's applications belong to it). Aborts 422 when full.
     */
    public function acceptWithinCapacity(): void
    {
        DB::transaction(function () {
            Campaign::whereKey($this->campaign_id)->lockForUpdate()->first();

            $offer = Offer::with('campaign')->find($this->offer_id);

            abort_if($offer && $offer->effectiveRemainingSlots() === 0, 422, 'This offer has no open slots left.');

            $this->update(['status' => 'accepted']);
        });
    }

    /**
     * The one derived status vocabulary every list shows (influencer
     * /offers, brand /applications, admin): pending | expired | rejected |
     * accepted (no visit yet) | proposed | scheduled | completed |
     * cancelled | no_show (the Visit's own status once one exists).
     * Needs `offer` and `visit` loaded to avoid lazy loads.
     */
    public function displayStatus(): string
    {
        if ($this->isExpired()) {
            return 'expired';
        }

        if ($this->status === 'accepted') {
            return $this->visit?->status ?? 'accepted';
        }

        return $this->status === 'rejected' ? 'rejected' : 'pending';
    }

    /** Every value displayStatus() can return, in filter-control order. */
    public const DISPLAY_STATUSES = ['pending', 'accepted', 'proposed', 'scheduled', 'completed', 'no_show', 'rejected', 'expired'];

    /**
     * Human label for a derived display status — ucfirst() alone renders
     * 'no_show' as "No_show".
     */
    public static function displayStatusLabel(string $displayStatus): string
    {
        return match ($displayStatus) {
            'no_show' => 'No-Show',
            default => ucfirst($displayStatus),
        };
    }
}
