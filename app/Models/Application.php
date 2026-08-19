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
        'message',
        'status',
        'initiated_by',
    ];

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

    public function isCompleted(): bool
    {
        return $this->status === 'accepted'
            && $this->visit?->completed_at !== null;
    }
}
