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

        if (!$key || mb_strlen($query) < 3) {
            return [];
        }

        $response = Http::get('https://api.locationiq.com/v1/autocomplete', [
            'key' => $key,
            'q' => $query,
            'format' => 'json',
            'limit' => 5,
            'dedupe' => 1,
        ]);

        if (!$response->successful()) {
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
}
