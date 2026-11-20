<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\BrandProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class BrandLocationsApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.locationiq.key' => 'test-key', 'services.locationiq.fake' => false]);
        Http::fake(['api.locationiq.com/*' => Http::response([
            ['place_id' => '111', 'display_name' => 'Rua Augusta 100, Lisbon, Portugal', 'lat' => '38.711', 'lon' => '-9.137', 'address' => ['house_number' => '100', 'road' => 'Rua Augusta', 'city' => 'Lisbon', 'country' => 'Portugal', 'country_code' => 'pt', 'postcode' => '1100-053']],
            ['place_id' => '222', 'display_name' => 'Rua da Rosa 45, Lisbon, Portugal', 'lat' => '38.713', 'lon' => '-9.145', 'address' => ['road' => 'Rua da Rosa', 'city' => 'Lisbon']],
        ])]);
        $this->brand = $this->makeBrand();
        Sanctum::actingAs($this->brand->user);
    }

    public function test_a_brand_searches_and_adds_a_location_by_place_id(): void
    {
        $before = $this->brand->locations()->count();

        $this->getJson('/api/v1/house/locations/search?q=ru')->assertStatus(422);
        $this->getJson('/api/v1/house/locations/search?q=rua')->assertOk()
            ->assertJsonPath('data.0.place_id', '111')->assertJsonPath('data.0.city', 'Lisbon');

        $this->postJson('/api/v1/house/locations', ['place_id' => '111'])->assertOk()
            ->assertJsonCount($before + 1, 'data');
        $added = $this->brand->locations()->latest('id')->first();
        $this->assertSame('Rua Augusta 100, Lisbon, Portugal', $added->formatted_address);
        $this->assertEqualsWithDelta(38.711, (float) $added->latitude, 0.0001);
        $this->assertSame('PT', $added->country_code);

        // Only results this brand was just shown can be added.
        $this->postJson('/api/v1/house/locations', ['place_id' => 'made-up'])->assertStatus(422);
        $other = $this->makeBrand();
        Sanctum::actingAs($other->user);
        $this->postJson('/api/v1/house/locations', ['place_id' => '222'])->assertStatus(422);
    }

    public function test_at_most_ten_locations_and_never_zero(): void
    {
        $this->brand->locations()->where('id', '!=', $this->brand->locations()->first()->id)->delete();
        $only = $this->brand->locations()->first();
        $this->deleteJson("/api/v1/house/locations/{$only->id}")->assertStatus(422)
            ->assertJsonPath('errors.location.0', 'You need at least one business location.');

        while ($this->brand->locations()->count() < BrandProfile::MAX_LOCATIONS) {
            $this->brand->locations()->create(['formatted_address' => 'Somewhere', 'latitude' => 1, 'longitude' => 1, 'provider' => 'locationiq']);
        }
        $this->getJson('/api/v1/house/locations/search?q=rua')->assertOk();
        $this->postJson('/api/v1/house/locations', ['place_id' => '111'])->assertStatus(422);
    }

    public function test_a_location_an_open_booking_uses_cannot_be_removed(): void
    {
        $this->brand->locations()->create(['formatted_address' => 'Second', 'latitude' => 1, 'longitude' => 1, 'provider' => 'locationiq']);
        $offer = $this->makeOffer($this->brand);
        $location = $this->brand->locations()->orderBy('id')->first();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2]);
        $c = app(CollaborationMachine::class)->request($this->makeInfluencer(), $offer, $slot, null, 1, $location->id);
        $this->assertSame($location->id, (int) $c->brand_location_id);

        $this->getJson('/api/v1/house/locations')->assertOk()->assertJsonPath('data.0.in_use', true);
        $this->deleteJson("/api/v1/house/locations/{$location->id}")->assertStatus(422);

        // Once the booking is over and no invitation names it, it can go.
        $c->forceFill(['status' => 'cancelled'])->save();
        $offer->locations()->delete();
        $this->deleteJson("/api/v1/house/locations/{$location->id}")->assertOk();
    }

    public function test_adding_the_first_location_completes_a_brand_with_a_photo(): void
    {
        $this->brand->locations()->delete();
        $this->brand->forceFill(['profile_completed_at' => null, 'profile_image' => 'storage/brands/x.webp'])->save();
        // The House card shows the business, not the contact person.
        $this->getJson('/api/v1/me')->assertJsonPath('profile_complete', false)
            ->assertJsonPath('display_name', $this->brand->business_name);

        $this->getJson('/api/v1/house/locations/search?q=rua');
        $this->postJson('/api/v1/house/locations', ['place_id' => '111'])->assertOk()->assertJsonPath('profile_complete', true);
        $this->getJson('/api/v1/me')->assertJsonPath('profile_complete', true);
    }

    public function test_locations_are_for_their_own_brand_only(): void
    {
        $theirs = $this->makeBrand()->locations()->first();
        $this->deleteJson("/api/v1/house/locations/{$theirs->id}")->assertNotFound();

        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->getJson('/api/v1/house/locations')->assertForbidden();
    }
}
