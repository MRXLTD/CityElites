<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandLocation extends Model
{
    protected $fillable = [
        'brand_profile_id',
        'formatted_address',
        'address_line1',
        'city',
        'admin_area',
        'country',
        'country_code',
        'postal_code',
        'latitude',
        'longitude',
        'provider',
        'external_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }
}
