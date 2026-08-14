<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AudienceSegment extends Model
{
    protected $fillable = [
        'name',
        'min_age',
        'max_age',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'min_age' => 'integer',
            'max_age' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function influencerAudiences(): HasMany
    {
        return $this->hasMany(InfluencerAudience::class);
    }
}