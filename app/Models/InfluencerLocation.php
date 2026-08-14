<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfluencerLocation extends Model
{
    protected $fillable = [
        'influencer_profile_id',
        'location_id',
        'sort_order',
    ];

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}