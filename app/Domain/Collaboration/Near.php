<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerProfile;
use App\Models\Offer;

/** How far apart two places are. */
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

    /** Whether an invitation is near one of a creator's own cities; a gift that is sent comes to them. */
    public static function reaches(InfluencerProfile $creator, Offer $offer): bool
    {
        if ($offer->isSent()) {
            return true;
        }
        $creator->loadMissing('locations.location');

        // A brand without a place says itself how far it goes.
        return $offer->eligibleLocations()->contains(fn ($place) => self::any($creator->locations->pluck('location'), [$place], max((int) config('notices.near_km'), (int) $place->radius_km)));
    }
}
