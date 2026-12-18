<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Campaign extends Model
{
    /** An invitation's (collection's) niches, at most (user decision 2026-12-18). */
    public const MAX_NICHES = 4;

    protected $fillable = [
        'brand_profile_id',
        'name',
        'description',
        'feature_image',
        'is_featured',
        'starts_at',
        'ends_at',
        'capacity_mode',
        'total_slots',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'total_slots' => 'integer',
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

    /**
     * The campaign's shared content-niche theme — stays campaign-level
     * (not per-offer) even though collaboration type/payment/reach
     * requirements moved down to Offer: niches describe *what the
     * campaign is about*, which doesn't vary by which specific offer an
     * influencer picks, only timing/deliverable/reward does.
     */
    public function niches(): HasMany
    {
        return $this->hasMany(CampaignNiche::class);
    }

    /** v2 bookings across its invitations. */
    public function collaborations(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(\App\Domain\Collaboration\Collaboration::class, Offer::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * Accepted applications across EVERY offer under this campaign —
     * only meaningful for capacity_mode === 'campaign', where slots pool
     * across offers rather than being capped per-offer (see Offer::
     * remainingSlots() for that mode instead).
     */
    public function acceptedApplicationsCount(): int
    {
        return $this->applications()->accepted()->count();
    }

    public function remainingSlots(): ?int
    {
        if ($this->total_slots === null) {
            return null;
        }

        return max(0, $this->total_slots - $this->acceptedApplicationsCount());
    }

    /**
     * feature_image stores either a legacy curated-stock filename (from
     * before the upload-and-crop flow existed, resolved against the
     * bundled gfx/images/pictures set) or a path this app generated
     * itself when the brand uploaded and cropped their own cover image
     * (CampaignController::uploadCoverImage(), already relative to
     * public/ — e.g. "storage/campaigns/{uuid}.webp"). Centralized here
     * so every display call site resolves both the same way instead of
     * hardcoding the gfx/images/pictures path and silently breaking on
     * newly-uploaded campaigns. Offer has its own identical accessor —
     * kept as two small copies rather than a shared trait/helper, since
     * this exact "legacy stock vs. uploaded path" duality is itself a
     * historical artifact of Campaign's own upload flow that Offer never
     * had a "legacy stock" era for — not worth abstracting over for two
     * near-identical five-line methods.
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

    /**
     * Create one or more Offers under this campaign from a single
     * submission — collaboration type, brand brief, payment,
     * eligibility (min_followers/platforms/allow_ineligible_to_apply),
     * and a cover image all live on the Offer itself now (see the
     * Twenty-second-round rearchitecture in CLAUDE.md — different
     * offers within one campaign can genuinely differ, e.g. a
     * "three-course dinner + IG Story" offer vs. a "wine tasting +
     * TikTok Reel" offer under the same restaurant campaign), so
     * $offerData carries all of that alongside the timing/capacity
     * fields this method already handled. "Date range" timing creates
     * one Offer spanning visit_window_start/end; "specific dates" timing
     * creates one Offer per date (1-5), each a single-day window
     * (start === end) — every other field is identical across them
     * (they came from one form submission), and each becomes a fully
     * independent, individually editable Offer row from that point on
     * (no batch/grouping concept is tracked).
     */
    public function createOffersFromData(array $offerData): Collection
    {
        $baseAttributes = [
            'name' => $offerData['name'] ?? null,
            'location_mode' => $offerData['location_mode'],
            'collaboration_type' => $offerData['collaboration_type'],
            'brand_brief' => $offerData['brand_brief'],
            'payment_type' => $offerData['payment_type'],
            'cash_amount' => $offerData['cash_amount'] ?? null,
            'cash_description' => $offerData['cash_description'] ?? null,
            'comped_description' => $offerData['comped_description'] ?? null,
            'min_followers' => $offerData['min_followers'] ?? null,
            'allow_ineligible_to_apply' => $offerData['allow_ineligible_to_apply'] ?? false,
            'feature_image' => $offerData['feature_image'],
            'slots' => $offerData['slots'] ?? null,
            'guests_allowed' => $offerData['guests_allowed'] ?? 0,
        ];

        $dateWindows = $offerData['timing_mode'] === 'specific'
            ? collect($offerData['dates'])->map(fn ($date) => [$date, $date])
            : collect([[$offerData['visit_window_start'] ?? null, $offerData['visit_window_end'] ?? null]]);

        return $dateWindows->map(function (array $window) use ($baseAttributes, $offerData) {
            $offer = $this->offers()->create($baseAttributes + [
                'visit_window_start' => $window[0],
                'visit_window_end' => $window[1],
            ]);

            foreach ($offerData['platforms'] ?? [] as $platform) {
                $offer->platforms()->create(['platform' => $platform]);
            }

            if ($offerData['location_mode'] === 'specific') {
                foreach ($offerData['location_ids'] ?? [] as $locationId) {
                    $offer->locations()->create(['brand_location_id' => $locationId]);
                }
            }

            return $offer;
        });
    }
}
