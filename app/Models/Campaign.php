<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    protected $fillable = [
        'brand_profile_id',
        'name',
        'description',
        'feature_image',
        'is_featured',
        'starts_at',
        'ends_at',
        'capacity_mode',
        'total_slots',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'total_slots' => 'integer',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }
}
