<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferNiche extends Model
{
    protected $fillable = [
        'offer_id',
        'content_niche_id',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function contentNiche(): BelongsTo
    {
        return $this->belongsTo(ContentNiche::class);
    }
}
