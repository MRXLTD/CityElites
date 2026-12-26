<?php

namespace App\Domain\Travel;

use App\Domain\Collaboration\OfferSlot;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\Offer;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;

/** How far apart two places are, and where a creator is on a day. */
final class Near
{
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $h = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 12742 * asin(min(1, sqrt($h)));
    }

    /**
     * Whether two lists of places meet somewhere. A place is anything with a
     * latitude and a longitude; one without them is nowhere.
     *
     * @param  iterable<int, object|null>  $these
     * @param  iterable<int, object|null>  $those
     */
    public static function any(iterable $these, iterable $those, int $km): bool
    {
        $known = fn (iterable $places) => collect($places)->filter(fn ($p) => $p?->latitude !== null && $p->longitude !== null);
        $there = $known($those);

        return $known($these)->contains(fn ($a) => $there->contains(
            fn ($b) => self::km((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude) <= $km,
        ));
    }

    /**
     * Where a creator is on that day: in the city of their trip, else in their
     * own cities. (`trips` and `locations.location` are loaded when they aren't.)
     *
     * @return Collection<int, Location>
     */
    public static function whereabouts(InfluencerProfile $creator, CarbonInterface $day): Collection
    {
        $creator->loadMissing('trips.location', 'locations.location');
        $away = $creator->trips->filter(fn (Trip $t) => $t->covers($day))->pluck('location')->filter();

        return $away->isNotEmpty() ? $away->values() : $creator->locations->pluck('location')->filter()->values();
    }

    /** Whether an invitation is within a creator's reach: near home, or near where a trip takes them on one of its dates. */
    public static function reaches(InfluencerProfile $creator, Offer $offer): bool
    {
        $creator->loadMissing('trips.location', 'locations.location');
        $places = $offer->eligibleLocations();
        $km = (int) config('notices.near_km');

        return self::any($creator->locations->pluck('location'), $places, $km) || self::trip($creator, $offer) !== null;
    }

    /** The trip that takes them there on one of its dates. */
    public static function trip(InfluencerProfile $creator, Offer $offer): ?Trip
    {
        $creator->loadMissing('trips.location');
        $places = $offer->eligibleLocations();

        return $creator->trips->first(fn (Trip $t) => self::any([$t->location], $places, (int) config('notices.near_km'))
            && $offer->bookingSlots->contains(fn (OfferSlot $s) => ! $s->is_blackout && $s->starts_at->isFuture() && $t->covers($s->starts_at)));
    }

    /**
     * Rows whose place (two columns) is within reach of any of these places.
     *
     * @param  iterable<int, object|null>  $places
     */
    public static function where(Builder $query, string $lat, string $lng, iterable $places, int $km): void
    {
        $known = collect($places)->filter(fn ($p) => $p?->latitude !== null && $p->longitude !== null);
        if ($known->isEmpty()) {
            $query->whereRaw('false');

            return;
        }
        $query->where(function (Builder $any) use ($known, $lat, $lng, $km) {
            foreach ($known as $p) {
                $any->orWhereRaw(
                    "12742 * asin(least(1, sqrt(power(sin(radians({$lat} - ?) / 2), 2) + cos(radians(?)) * cos(radians({$lat})) * power(sin(radians({$lng} - ?) / 2), 2)))) <= ?",
                    [(float) $p->latitude, (float) $p->latitude, (float) $p->longitude, $km],
                );
            }
        });
    }
}
