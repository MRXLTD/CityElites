<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignNiche extends Model
{
    protected $fillable = [
        'campaign_id',
        'content_niche_id',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contentNiche(): BelongsTo
    {
        return $this->belongsTo(ContentNiche::class);
    }
}
