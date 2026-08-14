<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfluencerNiche extends Model
{
    protected $table = 'influencer_content_niches';

    protected $fillable = [
        'influencer_profile_id',
        'content_niche_id',
    ];

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    public function contentNiche(): BelongsTo
    {
        return $this->belongsTo(ContentNiche::class);
    }
}
