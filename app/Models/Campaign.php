<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Campaign extends Model
{
    protected $fillable = [
        'brand_profile_id',
        'name',
        'description',
        'feature_image',
        'is_featured',
        'starts_at',
        'ends_at',
        'collaboration_type',
        'brand_brief',
        'payment_type',
        'cash_amount',
        'comped_description',
        'capacity_mode',
        'total_slots',
        'min_followers',
        'allow_ineligible_to_apply',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'cash_amount' => 'decimal:2',
            'total_slots' => 'integer',
            'min_followers' => 'integer',
            'allow_ineligible_to_apply' => 'boolean',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function niches(): HasMany
    {
        return $this->hasMany(CampaignNiche::class);
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(CampaignPlatform::class);
    }

    /**
     * Create one or more Offers (bookable date-slots) under this campaign
     * from a single submission. Offers no longer carry their own name/
     * description/collaboration type/payment/eligibility — those are all
     * defined once on the Campaign itself; an Offer is purely "when is
     * this bookable and how many can redeem it". "Date range" timing
     * creates one Offer spanning visit_window_start/end; "specific dates"
     * timing creates one Offer per date (1-5), each a single-day window
     * (start === end) — every other field is identical across them, and
     * each becomes a fully independent, individually editable Offer row
     * from that point on (no batch/grouping concept is tracked).
     */
    public function createOffersFromTiming(array $timingData): Collection
    {
        $baseAttributes = [
            'slots' => $timingData['slots'] ?? null,
            'guests_allowed' => $timingData['guests_allowed'] ?? 0,
            'application_deadline' => $timingData['application_deadline'] ?? null,
        ];

        $dateWindows = $timingData['timing_mode'] === 'specific'
            ? collect($timingData['dates'])->map(fn ($date) => [$date, $date])
            : collect([[$timingData['visit_window_start'] ?? null, $timingData['visit_window_end'] ?? null]]);

        return $dateWindows->map(fn (array $window) => $this->offers()->create($baseAttributes + [
            'visit_window_start' => $window[0],
            'visit_window_end' => $window[1],
        ]));
    }
}
