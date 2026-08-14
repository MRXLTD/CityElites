<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = [
        'name',
        'country',
        'country_code',
        'admin_area',
        'latitude',
        'longitude',
        'population',
        'provider',
        'external_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'population' => 'integer',
        ];
    }

    public function influencerLocations(): HasMany
    {
        return $this->hasMany(InfluencerLocation::class);
    }
}