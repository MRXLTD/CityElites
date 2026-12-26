<?php

namespace App\Domain\Travel;

use App\Models\InfluencerProfile;
use App\Models\Location;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A creator away from home (user decision 2026-12-25): brands see in the Club
 * who is coming to their city, the creator sees what is open there on those
 * days, and it stands on their profile until it is over.
 */
class Trip extends Model
{
    /** Ahead at the same time. */
    public const MAX = 10;

    /** Days a trip may last, and how far ahead it may begin. */
    public const LONGEST = 90;

    public const AHEAD = 365;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function influencerProfile(): BelongsTo
    {
        return $this->belongsTo(InfluencerProfile::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Now or later, the next one first. @param Builder<Trip> $query */
    public function scopeAhead(Builder $query): void
    {
        $query->where('ends_on', '>=', today()->toDateString())->orderBy('starts_on')->orderBy('id');
    }

    public function covers(CarbonInterface $day): bool
    {
        return $day->toDateString() >= $this->starts_on->toDateString() && $day->toDateString() <= $this->ends_on->toDateString();
    }

    /** @return array{id: int, city_id: int, city: string, country: string|null, lat: float|null, lng: float|null, starts_on: string, ends_on: string} */
    public function row(): array
    {
        return [
            'id' => (int) $this->id,
            'city_id' => (int) $this->location_id,
            'city' => (string) $this->location?->name,
            'country' => $this->location?->country === null ? null : (string) $this->location->country,
            'lat' => $this->location?->latitude === null ? null : (float) $this->location->latitude,
            'lng' => $this->location?->longitude === null ? null : (float) $this->location->longitude,
            'starts_on' => (string) $this->starts_on->toDateString(),
            'ends_on' => (string) $this->ends_on->toDateString(),
        ];
    }
}
