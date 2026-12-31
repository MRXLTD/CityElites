<?php

namespace App\Domain\Membership;

use App\Models\Location;

/** The countries whose people and brands may join (Admin → Settings; user decision 2026-12-30). None set: every country. */
final class Countries
{
    /** @return list<string> two-letter codes, in the admin's order */
    public static function codes(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $c) => strtoupper(trim($c)), explode(',', (string) config('membership.countries'))), fn (string $c) => preg_match('/^[A-Z]{2}$/', $c) === 1)));
    }

    /** @return list<array{code: string, name: string}> */
    public static function choices(): array
    {
        $codes = self::codes();
        $names = Location::query()->whereNotNull('country_code')->when($codes !== [], fn ($q) => $q->whereIn('country_code', $codes))
            ->distinct()->orderBy('country')->pluck('country', 'country_code');

        return collect($codes ?: $names->keys())->filter(fn ($c) => isset($names[$c]))->map(fn ($c) => ['code' => (string) $c, 'name' => (string) $names[$c]])->values()->all();
    }

    public static function open(?string $code): bool
    {
        return self::codes() === [] || in_array(strtoupper((string) $code), self::codes(), true);
    }

    /** The rules for a city somebody joins with. @return list<mixed> */
    public static function cityRules(): array
    {
        return ['required', 'integer', function (string $field, mixed $value, \Closure $fail) {
            $city = Location::query()->find((int) $value);
            if ($city === null || ! self::open($city->country_code)) {
                $fail(w('Choose a city from the list.'));
            }
        }];
    }
}
