<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferLocation extends Model
{
    protected $fillable = [
        'offer_id',
        'brand_location_id',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function brandLocation(): BelongsTo
    {
        return $this->belongsTo(BrandLocation::class);
    }
}
