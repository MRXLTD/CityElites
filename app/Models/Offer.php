<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Offer extends Model
{
    protected $fillable = [
        'campaign_id',
        'name',
        'location_mode',
        'collaboration_type',
        'brand_brief',
        'payment_type',
        'cash_amount',
        'cash_description',
        'comped_description',
        'min_followers',
        'allow_ineligible_to_apply',
        'feature_image',
        'slots',
        'guests_allowed',
        'visit_window_start',
        'visit_window_end',
    ];

    protected function casts(): array
    {
        return [
            'cash_amount' => 'decimal:2',
            'min_followers' => 'integer',
            'allow_ineligible_to_apply' => 'boolean',
            'slots' => 'integer',
            'guests_allowed' => 'integer',
            'visit_window_start' => 'date',
            'visit_window_end' => 'date',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(OfferPlatform::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(OfferLocation::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * Accepted applications only — the only ones that actually hold a
     * slot (see Application::scopeAccepted()).
     */
    public function acceptedApplicationsCount(): int
    {
        return $this->applications()->accepted()->count();
    }

    /**
     * How many more applications this offer can accept before it's full —
     * null means unlimited (no `slots` cap set). Only meaningful on its
     * own when the parent Campaign's capacity_mode is 'offer' — under
     * 'campaign' mode, capacity pools across every offer in the campaign
     * instead (see Campaign::remainingSlots()); use
     * effectiveRemainingSlots() below rather than this directly unless
     * you've already confirmed the mode yourself.
     */
    public function remainingSlots(): ?int
    {
        if ($this->slots === null) {
            return null;
        }

        return max(0, $this->slots - $this->acceptedApplicationsCount());
    }

    /**
     * The single method callers (accept-time enforcement, "spots left"
     * display) should actually call — resolves the right capacity source
     * for this offer's own campaign's capacity_mode, so nothing has to
     * duplicate that branch itself.
     */
    public function effectiveRemainingSlots(): ?int
    {
        if ($this->campaign->capacity_mode === 'campaign') {
            return $this->campaign->remainingSlots();
        }

        return $this->remainingSlots();
    }

    public function isFull(): bool
    {
        return $this->effectiveRemainingSlots() === 0;
    }

    /**
     * Falls back to the campaign name when no offer-specific name was
     * given at creation — surfaced on the offer-centric Chats list and
     * in chat event-card subtitles.
     */
    public function displayName(): string
    {
        return $this->name ?: ($this->campaign?->name ?? '');
    }

    /**
     * The actual set of BrandLocation rows this offer can be visited at —
     * 'all' mode resolves DYNAMICALLY against the brand's current
     * location list (so an offer created before a new location was added
     * automatically covers it too, no backfill needed), 'specific' mode
     * returns exactly the pivoted set. Callers in a loop (discovery,
     * apply-flow) should eager-load `campaign.brandProfile.locations` and
     * `locations.brandLocation` first to avoid N+1s — this method itself
     * doesn't force an eager load, matching CampaignEligibilityService's
     * own "caller's responsibility" convention.
     */
    public function eligibleLocations(): Collection
    {
        if ($this->location_mode === 'all') {
            return $this->campaign->brandProfile->locations;
        }

        return $this->locations
            ->map(fn (OfferLocation $offerLocation) => $offerLocation->brandLocation)
            ->filter()
            ->values();
    }

    /**
     * A single exact day (visit_window_start === visit_window_end) rather
     * than a real range — the one shared definition, replacing what used
     * to be several separately-duplicated inline copies of the identical
     * equalTo() comparison across ApplicationController::dateLabel(),
     * BrandApplicationController::dateLabel(), InfluencerProfileController::
     * dateLabel(), and OfferController::edit().
     */
    public function isSpecificDate(): bool
    {
        return $this->visit_window_start !== null
            && $this->visit_window_end !== null
            && $this->visit_window_start->equalTo($this->visit_window_end);
    }

    /**
     * Same legacy-stock-vs-uploaded-path resolution as
     * Campaign::featureImageUrl() — see that method's docblock. Offer
     * never had a "curated stock" era of its own (this field didn't
     * exist on Offer until the Twenty-second-round rearchitecture, by
     * which point uploads were already the only path), so in practice
     * every Offer's feature_image is always an uploaded
     * "storage/campaigns/{uuid}.webp" path — the legacy-stock branch
     * only exists here for symmetry with Campaign's own accessor and to
     * fail safe rather than mis-resolve if that ever isn't true.
     */
    public function featureImageUrl(): ?string
    {
        if (! $this->feature_image) {
            return null;
        }

        if (str_starts_with($this->feature_image, 'storage/campaigns/')) {
            return asset($this->feature_image);
        }

        return asset('gfx/images/pictures/'.$this->feature_image);
    }
}
