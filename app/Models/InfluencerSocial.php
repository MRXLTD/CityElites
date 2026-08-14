<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfluencerSocial extends Model
{
    protected $table = 'influencer_social_accounts';

    protected $fillable = [
        'influencer_profile_id',
        'platform',
        'username',
        'following_count',
    ];

    protected function casts(): array
    {
        return [
            'following_count' => 'integer',
        ];
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }
}