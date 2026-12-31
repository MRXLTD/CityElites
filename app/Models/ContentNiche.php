<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentNiche extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /** Its name as members read it: the admin's words, in their language. */
    public function label(): string
    {
        return w((string) $this->name);
    }

    public function influencerNiches(): HasMany
    {
        return $this->hasMany(InfluencerNiche::class);
    }
}