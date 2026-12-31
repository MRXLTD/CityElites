<?php

namespace App\Domain\Collaboration;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Location;
use App\Models\Offer;
use App\Models\OfferLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Where a brand works: its addresses, or, without a place of its own, the
 * cities it comes to (user decision 2026-12-30: "Remote"). It has one kind at a
 * time. An address can be corrected or given up while creators are booked
 * there: its invitations move along, whoever is booked is asked and keeps the
 * old address until they agree.
 */
final class Places
{
    /** How far around its city a brand works, to choose from. */
    public const RADIUS = [10, 25, 50, 100];

    public function __construct(private readonly CollaborationMachine $machine) {}

    public static function isRemote(BrandProfile $brand): bool
    {
        return $brand->locations->contains(fn (BrandLocation $l) => $l->remote);
    }

    /** @param array<string, mixed> $attributes from areaAttributes(), a search result or the admin */
    public function add(BrandProfile $brand, array $attributes): BrandLocation
    {
        return DB::transaction(function () use ($brand, $attributes) {
            $others = $brand->locations()->where('remote', ! ($attributes['remote'] ?? false))->get();
            // The first of the other kind changes the brand over.
            if ($others->contains(fn (BrandLocation $l) => $l->isInUse())
                || ($others->isNotEmpty() && Offer::query()->where('brand_profile_id', $brand->id)->where('status', 'active')->where('collaboration_type', '!=', 'gift')->bookable()->exists())) {
                throw ValidationException::withMessages(['location' => $others->first()->remote
                    ? w('Live invitations or open bookings still use your cities. You can switch once they are over.')
                    : w('Live invitations or open bookings still use your locations. You can switch once they are over.')]);
            }
            $others->each(fn (BrandLocation $l) => $this->retire($l));
            if ($brand->locations()->count() >= BrandProfile::MAX_LOCATIONS) {
                throw ValidationException::withMessages(['location' => w('You can add up to {max_locations} locations.', ['max_locations' => BrandProfile::MAX_LOCATIONS])]);
            }
            Plans::require($brand, Feature::Locations);
            $new = $brand->locations()->create($attributes);
            $brand->unsetRelation('locations');
            $brand->completeIfReady();

            return $new;
        });
    }

    /** A city and how far around it. @return array<string, mixed> */
    public static function area(int $cityId, int $radius): array
    {
        $city = Location::query()->whereNotNull('latitude')->findOrFail($cityId);

        return [
            'remote' => true, 'radius_km' => $radius, 'formatted_address' => w('Remote'), 'address_line1' => null, 'city' => $city->name,
            'admin_area' => null, 'country' => null, 'country_code' => $city->country_code, 'postal_code' => null,
            'latitude' => (float) $city->latitude, 'longitude' => (float) $city->longitude, 'provider' => 'city', 'external_id' => (string) $city->id,
        ];
    }

    /** Another address (or city) for the same place. @param array<string, mixed> $attributes */
    public function change(BrandLocation $place, array $attributes, User $actor): void
    {
        DB::transaction(function () use ($place, $attributes, $actor) {
            if ($place->remote || ! Collaboration::query()->where('brand_location_id', $place->id)->exists()) {
                $place->update($attributes);

                return;
            }
            // Every booking keeps the address it was made for; those still to come are asked about the new one.
            $old = $place->replicate(['id'])->fill(['one_off' => true]);
            $old->save();
            Collaboration::query()->where('brand_location_id', $place->id)->update(['brand_location_id' => $old->id]);
            $place->update($attributes);
            $this->machine->placeMoved($old, $place, $actor);
        });
    }

    /** A place goes; what still uses it moves to another one of the brand. */
    public function remove(BrandLocation $place, ?BrandLocation $instead, User $actor): void
    {
        DB::transaction(function () use ($place, $instead, $actor) {
            if ($instead !== null) {
                foreach (OfferLocation::query()->where('brand_location_id', $place->id)->get() as $used) {
                    OfferLocation::query()->where('offer_id', $used->offer_id)->where('brand_location_id', $instead->id)->exists()
                        ? $used->delete()
                        : $used->update(['brand_location_id' => $instead->id]);
                }
                // Nobody comes to a city of a remote brand: there is nothing to agree to.
                $place->remote
                    ? Collaboration::query()->where('brand_location_id', $place->id)->update(['brand_location_id' => $instead->id])
                    : $this->machine->placeMoved($place, $instead, $actor);
            }
            $this->retire($place);
        });
    }

    /** Gone from the brand's list; kept for the bookings that were there. */
    private function retire(BrandLocation $place): void
    {
        if (! Collaboration::query()->where('brand_location_id', $place->id)->exists()) {
            $place->delete();

            return;
        }
        DB::table('brand_team_locations')->where('brand_location_id', $place->id)->delete();
        $place->update(['one_off' => true]);
        BrandLocation::nobodyWithoutPlaces((int) $place->brand_profile_id);
    }
}
