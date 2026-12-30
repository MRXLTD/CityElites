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

    /**
     * Cities whose name begins like that, the largest first; in one country when given.
     *
     * @return list<array{id: int, name: string, country: string|null}>
     */
    public static function startingWith(string $text, ?string $country = null): array
    {
        return self::query()->when($country, fn ($q) => $q->where('country_code', $country))->where('name', 'ilike', addcslashes($text, '%_\\').'%')
            ->orderByDesc('population')->limit(10)->get(['id', 'name', 'country'])
            ->map(fn (self $l) => ['id' => (int) $l->id, 'name' => (string) $l->name, 'country' => $l->country === null ? null : (string) $l->country])
            ->all();
    }

    public function influencerLocations(): HasMany
    {
        return $this->hasMany(InfluencerLocation::class);
    }
}