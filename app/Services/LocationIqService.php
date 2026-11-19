<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LocationIqService
{
    /**
     * Search for addresses matching the given query via LocationIQ's
     * autocomplete API. Returns a plain array of results shaped for the
     * frontend address picker, or an empty array on any failure.
     */
    public function search(string $query): array
    {
        $key = config('services.locationiq.key');

        if (mb_strlen($query) >= 3 && config('services.locationiq.fake')) {
            return self::fakeResults($query);
        }

        if (! $key || mb_strlen($query) < 3) {
            return [];
        }

        $response = Http::get('https://api.locationiq.com/v1/autocomplete', [
            'key' => $key,
            'q' => $query,
            'format' => 'json',
            'limit' => 5,
            'dedupe' => 1,
        ]);

        if (! $response->successful()) {
            Log::warning('LocationIQ autocomplete request failed', [
                'status' => $response->status(),
            ]);

            return [];
        }

        return collect($response->json())
            ->map(function ($result) {
                $address = $result['address'] ?? [];

                return [
                    'place_id' => $result['place_id'] ?? null,
                    'display_name' => $result['display_name'] ?? '',
                    'latitude' => $result['lat'] ?? null,
                    'longitude' => $result['lon'] ?? null,
                    'address_line1' => trim(
                        ($address['house_number'] ?? '').' '.($address['road'] ?? '')
                    ),
                    'city' => $address['city']
                        ?? $address['town']
                        ?? $address['village']
                        ?? $address['suburb']
                        ?? null,
                    'admin_area' => $address['state'] ?? null,
                    'country' => $address['country'] ?? null,
                    'country_code' => isset($address['country_code'])
                        ? strtoupper($address['country_code'])
                        : null,
                    'postal_code' => $address['postcode'] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    /** Canned addresses for the bin/browse sandbox (LOCATIONIQ_FAKE=true). */
    private static function fakeResults(string $query): array
    {
        $all = [
            ['fake-1', 'Rua Augusta 100, Baixa, Lisbon, 1100-053, Portugal', 38.7110, -9.1371, 'Rua Augusta 100', 'Lisbon', '1100-053'],
            ['fake-2', 'Rua da Rosa 45, Bairro Alto, Lisbon, 1200-385, Portugal', 38.7139, -9.1450, 'Rua da Rosa 45', 'Lisbon', '1200-385'],
            ['fake-3', 'Avenida da Liberdade 180, Lisbon, 1250-146, Portugal', 38.7206, -9.1460, 'Avenida da Liberdade 180', 'Lisbon', '1250-146'],
            ['fake-4', 'Rua das Flores 12, Porto, 4050-262, Portugal', 41.1430, -8.6130, 'Rua das Flores 12', 'Porto', '4050-262'],
        ];
        $q = mb_strtolower($query);

        return collect($all)
            ->filter(fn ($r) => str_contains(mb_strtolower($r[1]), $q))
            ->map(fn ($r) => [
                'place_id' => $r[0], 'display_name' => $r[1], 'latitude' => (string) $r[2], 'longitude' => (string) $r[3],
                'address_line1' => $r[4], 'city' => $r[5], 'admin_area' => null, 'country' => 'Portugal', 'country_code' => 'PT', 'postal_code' => $r[6],
            ])->values()->all();
    }
}
