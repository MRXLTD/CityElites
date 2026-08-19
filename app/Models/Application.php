<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'recommended',
        'recommended_at',
    ];

    protected function casts(): array
    {
        return [
            'recommended' => 'boolean',
            'recommended_at' => 'datetime',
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

    /**
     * "Completed" — accepted, and the offer's own visit date has
     * already passed. The single shared definition of this predicate,
     * used both as a query scope (InfluencerProfile's stat methods) and
     * via isCompleted() (BrandApplicationController's display_status
     * derivation) — same "one definition, not two copies that can
     * drift" reasoning already established for CampaignEligibilityService
     * elsewhere in this app. There's no real QR-scan completion event
     * to hook this to yet (see CLAUDE.md's "Not started yet"), so this
     * stays a date-based inference rather than a stored flag.
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'accepted')
            ->whereHas('offer', fn (Builder $offerQuery) => $offerQuery->whereDate('visit_window_end', '<', now()->toDateString()));
    }

    /**
     * PHP-side equivalent of scopeCompleted()'s own date predicate —
     * deliberately NOT Carbon's ->isPast() (a real bug this used to have):
     * visit_window_end is cast as a date-only column, so Carbon parses it
     * as midnight of that day, and ->isPast() compares against the exact
     * current moment — meaning an offer ending TODAY reads as "already
     * past" from 12:00am onward, hours before the day it's actually
     * still valid for is over. Comparing date strings instead (matching
     * scopeCompleted()'s own `< today` SQL) keeps the whole day valid,
     * only expiring starting the day after.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'accepted'
            && $this->offer?->visit_window_end
            && $this->offer->visit_window_end->toDateString() < now()->toDateString();
    }
}
