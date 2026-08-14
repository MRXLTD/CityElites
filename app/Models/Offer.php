<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = [
        'campaign_id',
        'name',
        'description',
        'collaboration_type',
        'brand_brief',
        'payment_type',
        'cash_amount',
        'comped_description',
        'slots',
        'guests_allowed',
        'min_followers',
        'allow_ineligible_to_apply',
        'application_deadline',
        'visit_window_start',
        'visit_window_end',
    ];

    protected function casts(): array
    {
        return [
            'cash_amount' => 'decimal:2',
            'slots' => 'integer',
            'guests_allowed' => 'integer',
            'min_followers' => 'integer',
            'allow_ineligible_to_apply' => 'boolean',
            'application_deadline' => 'date',
            'visit_window_start' => 'date',
            'visit_window_end' => 'date',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function niches(): HasMany
    {
        return $this->hasMany(OfferNiche::class);
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(OfferPlatform::class);
    }
}
