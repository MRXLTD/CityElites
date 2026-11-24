<?php

namespace App\Support;

use DateTimeZone;

/** The time zone of a place, from PHP's own zone list: the nearest zone city of its country. */
final class Timezones
{
    public static function near(float $lat, float $lng, ?string $countryCode = null): string
    {
        $names = [];
        if ($countryCode !== null && preg_match('/^[A-Za-z]{2}$/', $countryCode)) {
            $names = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper($countryCode)) ?: [];
        }

        $best = 'UTC';
        $bestDistance = INF;
        foreach ($names ?: DateTimeZone::listIdentifiers() as $name) {
            $at = (new DateTimeZone($name))->getLocation();
            if (! $at || ! isset($at['latitude']) || $name === 'UTC' || ($at['country_code'] ?? '??') === '??') {
                continue;
            }
            $dLat = deg2rad($at['latitude'] - $lat);
            $dLng = deg2rad($at['longitude'] - $lng);
            $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($at['latitude'])) * sin($dLng / 2) ** 2;
            if ($h < $bestDistance) {
                [$best, $bestDistance] = [$name, $h];
            }
        }

        return $best;
    }
}
