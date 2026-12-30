<?php

namespace App\Domain\Identity;

use App\Models\BrandLocation;
use App\Models\BrandProfile;

/**
 * When a brand is open: the seven days (1 = Monday) it keeps in its About, for
 * every location that has no week of its own (user decision 2026-12-30). A
 * date for "any time" starts with these hours.
 *
 * @phpstan-type Week list<array{day: int, opens: string|null, closes: string|null}>
 */
final class OpeningHours
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(string $key = 'hours'): array
    {
        return [
            $key => ['present', 'nullable', 'array', 'max:7'],
            $key.'.*.day' => ['required', 'integer', 'between:1,7', 'distinct'],
            /** Both, or closed that day. */
            $key.'.*.opens' => ['nullable', 'date_format:H:i'],
            $key.'.*.closes' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * In the week's order; closed every day is no opening hours.
     *
     * @param  array<int, array{day: int|string, opens?: string|null, closes?: string|null}>|null  $week
     * @return Week|null
     */
    public static function from(?array $week): ?array
    {
        $hours = collect($week ?? [])->sortBy('day')->map(function (array $h) {
            $open = ! empty($h['opens']) && ! empty($h['closes']);

            return ['day' => (int) $h['day'], 'opens' => $open ? (string) $h['opens'] : null, 'closes' => $open ? (string) $h['closes'] : null];
        })->values();

        return $hours->contains(fn (array $h) => $h['opens'] !== null) ? $hours->all() : null;
    }

    /** @return Week|null */
    public static function ofBrand(?BrandProfile $brand): ?array
    {
        return $brand?->user === null ? null : About::week(About::of($brand->user));
    }

    /**
     * A location's own week, else the brand's.
     *
     * @param  Week|null  $brands
     * @return Week|null
     */
    public static function of(BrandLocation $location, ?array $brands): ?array
    {
        return $location->hours ?? $brands;
    }
}
