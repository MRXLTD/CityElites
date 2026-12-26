<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\CollaborationException;
use App\Http\Controllers\Controller;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Services\LocationIqService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * The brand's business locations: 1 to BrandProfile::MAX_LOCATIONS addresses,
 * found through LocationIQ. A location is added by the `place_id` of a search
 * result this brand just received, so the address and coordinates always come
 * from the geocoder, never from the client.
 */
class LocationController extends Controller
{
    /**
     * List locations
     *
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool}>, max: int, profile_complete: bool}
     */
    public function index(Request $request): array
    {
        $brand = $this->brand($request);

        return $this->listing($brand);
    }

    /**
     * Search addresses
     *
     * LocationIQ autocomplete (at least 3 characters). Throttled: it is a
     * metered API.
     *
     * @return array{data: list<array{place_id: string, label: string, city: string|null}>}
     */
    public function search(Request $request, LocationIqService $geocoder): array
    {
        $brand = $this->brand($request);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:200']])['q']);

        $results = collect($geocoder->search($q))->filter(fn ($r) => ! empty($r['place_id']) && $r['latitude'] !== null && $r['longitude'] !== null)->values();
        foreach ($results as $r) {
            Cache::put($this->key($brand, (string) $r['place_id']), $r, now()->addMinutes(30));
        }

        return ['data' => $results->map(fn ($r) => [
            'place_id' => (string) $r['place_id'],
            'label' => (string) $r['display_name'],
            'city' => $r['city'] === null ? null : (string) $r['city'],
        ])->all()];
    }

    /**
     * Add a location
     *
     * By the `place_id` of a result from the search above.
     *
     * @return array{data: list<array{id: int, address: string, city: string|null, lat: float, lng: float, in_use: bool}>, max: int, profile_complete: bool}
     */
    public function store(Request $request): array
    {
        $brand = $this->brand($request);
        $placeId = (string) $request->validate(['place_id' => ['required', 'string', 'max:255']])['place_id'];

        if ($brand->locations()->count() >= BrandProfile::MAX_LOCATIONS) {
            throw ValidationException::withMessages(['place_id' => 'You can add up to '.BrandProfile::MAX_LOCATIONS.' locations.']);
        }
        Plans::require($brand, Feature::Locations);
        $r = Cache::get($this->key($brand, $placeId));
        if (! is_array($r)) {
            throw ValidationException::withMessages(['place_id' => 'Search for the address again, then pick it from the list.']);
        }

        $brand->locations()->create([
            'formatted_address' => mb_substr((string) $r['display_name'], 0, 500),
            'address_line1' => $r['address_line1'] ?: null,
            'city' => $r['city'],
            'admin_area' => $r['admin_area'],
            'country' => $r['country'],
            'country_code' => $r['country_code'],
            'postal_code' => $r['postal_code'],
            'latitude' => (float) $r['latitude'],
            'longitude' => (float) $r['longitude'],
            'provider' => 'locationiq',
            'external_id' => $placeId,
        ]);
        $brand->completeIfReady();

        return $this->listing($brand->fresh());
    }

    /**
     * Remove a location
     *
     * Not the last one, and not one an invitation or open booking still uses.
     *
     * @return array{data: list<array{id: int, address: string, city: string|null, lat: float, lng: float, in_use: bool}>, max: int, profile_complete: bool}
     */
    public function destroy(Request $request, BrandLocation $location): array
    {
        $brand = $this->brand($request);
        abort_unless($location->brand_profile_id === $brand->id, 404);

        if ($brand->locations()->count() <= 1) {
            throw ValidationException::withMessages(['location' => 'You need at least one business location.']);
        }
        if ($location->isInUse()) {
            throw ValidationException::withMessages(['location' => 'An invitation or an open booking uses this location. Change those first.']);
        }
        $location->delete();

        return $this->listing($brand);
    }

    private function listing(BrandProfile $brand): array
    {
        return [
            'data' => $brand->locations()->orderBy('id')->get()->map(fn (BrandLocation $l) => [
                'id' => (int) $l->id,
                'label' => $l->label(),
                'address' => (string) $l->formatted_address,
                'city' => $l->city === null ? null : (string) $l->city,
                'lat' => (float) $l->latitude,
                'lng' => (float) $l->longitude,
                'in_use' => (bool) $l->isInUse(),
            ])->all(),
            'max' => BrandProfile::MAX_LOCATIONS,
            'profile_complete' => (bool) $brand->profile_completed_at,
        ];
    }

    private function brand(Request $request): BrandProfile
    {
        $brand = $request->user()->brandProfile;
        if (! $brand) {
            throw CollaborationException::forbidden('not_a_brand');
        }

        return $brand;
    }

    private function key(BrandProfile $brand, string $placeId): string
    {
        return "locationiq:{$brand->id}:".sha1($placeId);
    }
}
