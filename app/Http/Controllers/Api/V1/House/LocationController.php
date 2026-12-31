<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\Near;
use App\Domain\Collaboration\Places;
use App\Domain\Identity\OpeningHours;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\House\PlaceRequest;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Location;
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
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, remote: bool, radius_km: int|null, city_id: int|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, max: int, profile_complete: bool, remote: bool, radius: list<int>}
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
            Cache::put(BrandLocation::searchKey($brand, (string) $r['place_id']), $r, now()->addMinutes(30));
        }

        return ['data' => $results->map(fn ($r) => [
            'place_id' => (string) $r['place_id'],
            'label' => (string) $r['display_name'],
            'city' => $r['city'] === null ? null : (string) $r['city'],
        ])->all()];
    }

    /**
     * Search cities
     *
     * For a brand without a place of its own: where it works. By name prefix, largest first.
     *
     * @return array{data: list<array{id: int, name: string, country: string|null}>}
     */
    public function cities(Request $request): array
    {
        $this->brand($request);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);

        return ['data' => Location::startingWith($q)];
    }

    /**
     * Add a location
     *
     * By the `place_id` of a result from the search above. A brand without a
     * place of its own adds a city instead (`city_id` from the search for
     * cities, with `radius_km`). The first of the other kind changes the brand
     * over: the ones it had are gone, which is refused while live invitations
     * or open bookings use them.
     *
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, remote: bool, radius_km: int|null, city_id: int|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, max: int, profile_complete: bool, remote: bool, radius: list<int>}
     */
    public function store(PlaceRequest $request, Places $places): array
    {
        $brand = $this->brand($request);
        // What the plan leaves out comes first, unless the brand changes over and has none left of the old ones.
        if ($brand->locations()->where('remote', ! $request->filled('city_id'))->doesntExist()) {
            Plans::require($brand, Feature::Locations);
        }
        $places->add($brand, $this->picked($request, $brand));

        return $this->listing($brand->fresh());
    }

    /**
     * Change a location
     *
     * Another address (`place_id`) or city (`city_id`, `radius_km`) in its
     * place. Invitations follow; undecided requests go on there, and creators
     * booked there are asked: until they agree, their booking keeps the old address.
     *
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, remote: bool, radius_km: int|null, city_id: int|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, max: int, profile_complete: bool, remote: bool, radius: list<int>}
     */
    public function update(PlaceRequest $request, BrandLocation $location, Places $places): array
    {
        $brand = $this->brand($request);
        abort_unless($location->brand_profile_id === $brand->id && ! $location->one_off, 404);
        $new = $this->picked($request, $brand);
        if ((bool) ($new['remote'] ?? false) !== (bool) $location->remote) {
            throw ValidationException::withMessages(['location' => w('Add it as a new one instead.')]);
        }
        $places->change($location, $new, $request->user());

        return $this->listing($brand->fresh());
    }

    /**
     * Remove a location
     *
     * Not the last one. While an invitation or an open booking uses it,
     * `instead` names another of yours: invitations move there, and creators
     * booked are asked, as when it changes.
     *
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, remote: bool, radius_km: int|null, city_id: int|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, max: int, profile_complete: bool, remote: bool, radius: list<int>}
     */
    public function destroy(Request $request, BrandLocation $location, Places $places): array
    {
        $brand = $this->brand($request);
        abort_unless($location->brand_profile_id === $brand->id && ! $location->one_off, 404);
        $instead = $request->validate(['instead' => ['nullable', 'integer']])['instead'] ?? null;
        $others = $brand->locations()->whereKeyNot($location->id)->get();

        if ($others->isEmpty()) {
            throw ValidationException::withMessages(['location' => w('You need at least one business location.')]);
        }
        // The nearest of a remote brand's other cities takes over by itself.
        $instead = $location->remote
            ? $others->sortBy(fn (BrandLocation $l) => Near::km((float) $l->latitude, (float) $l->longitude, (float) $location->latitude, (float) $location->longitude))->first()
            : $others->firstWhere('id', $instead);
        if ($instead === null && $location->isInUse()) {
            throw ValidationException::withMessages(['location' => w('An invitation or an open booking uses this location. Choose another one for them.')]);
        }
        $places->remove($location, $instead, $request->user());

        return $this->listing($brand->fresh());
    }

    /** @return array<string, mixed> the address or the city somebody picked */
    private function picked(PlaceRequest $request, BrandProfile $brand): array
    {
        $data = $request->validated();
        if (isset($data['city_id'])) {
            return Places::area((int) $data['city_id'], (int) $data['radius_km']);
        }
        $found = Cache::get(BrandLocation::searchKey($brand, $data['place_id']));
        if (! is_array($found)) {
            throw ValidationException::withMessages(['place_id' => w('Search for the address again, then pick it from the list.')]);
        }

        return BrandLocation::attributesFrom($found);
    }

    /**
     * Opening hours of a location
     *
     * The seven days, 1 = Monday, both times empty = closed; null: the same as
     * the brand's own, in its About.
     *
     * @return array{data: list<array{id: int, label: string, address: string, city: string|null, lat: float, lng: float, in_use: bool, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, remote: bool, radius_km: int|null, city_id: int|null}>, hours: list<array{day: int, opens: string|null, closes: string|null}>|null, max: int, profile_complete: bool, remote: bool, radius: list<int>}
     */
    public function hours(Request $request, BrandLocation $location): array
    {
        $brand = $this->brand($request);
        abort_unless($location->brand_profile_id === $brand->id && ! $location->one_off, 404);
        $location->update(['hours' => OpeningHours::from($request->validate(OpeningHours::rules())['hours'])]);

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
                /** A week of its own (1 = Monday, `opens` null = closed); null: the brand's, in `hours` below. */
                'hours' => $l->hours,
                /** A city this brand works in, without an address: `radius_km` around it. */
                'remote' => (bool) $l->remote,
                'radius_km' => $l->radius_km === null ? null : (int) $l->radius_km,
                'city_id' => $l->remote ? (int) $l->external_id : null,
            ])->all(),
            /** No place of its own: `data` are cities. */
            'remote' => (bool) $brand->locations()->where('remote', true)->exists(),
            /** The distances around a city to choose from, in kilometres. */
            'radius' => Places::RADIUS,
            'hours' => OpeningHours::ofBrand($brand),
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
}
