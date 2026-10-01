<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
