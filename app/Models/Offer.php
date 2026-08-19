<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = [
        'campaign_id',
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

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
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
