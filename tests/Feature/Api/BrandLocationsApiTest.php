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

    public function test_a_location_keeps_its_own_hours_and_a_date_for_any_time_has_a_beginning_and_an_end(): void
    {
        Sanctum::actingAs($this->brand->user);
        $week = fn (string $opens, string $closes) => array_map(fn (int $day) => ['day' => $day, 'opens' => $day === 7 ? null : $opens, 'closes' => $day === 7 ? null : $closes], range(1, 7));
        $this->putJson('/api/v1/account/about', ['hours' => $week('10:00', '18:00')])->assertOk();
        $id = $this->brand->locations()->firstOrFail()->id;

        $this->getJson('/api/v1/house/options')->assertOk()->assertJsonPath('hours.0.opens', '10:00')->assertJsonPath('locations.0.hours.0.opens', '10:00');
        $this->putJson("/api/v1/house/locations/{$id}/hours", ['hours' => $week('12:00', '20:00')])->assertOk()->assertJsonPath('data.0.hours.0.closes', '20:00')->assertJsonPath('hours.0.closes', '18:00');
        $this->getJson('/api/v1/house/options')->assertJsonPath('hours.0.opens', '10:00')->assertJsonPath('locations.0.hours.0.opens', '12:00')->assertJsonPath('locations.0.hours.6.opens', null);
        $this->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk()->assertJsonPath('locations.places.0.hours', ['Mon to Sat 12:00 – 20:00', 'Sunday Closed']);
        // Closed every day, or nothing: the brand's own again.
        $this->putJson("/api/v1/house/locations/{$id}/hours", ['hours' => null])->assertOk()->assertJsonPath('data.0.hours', null);
        $this->putJson("/api/v1/house/locations/{$id}/hours", [])->assertStatus(422);

        $other = $this->makeBrand();
        $this->putJson('/api/v1/house/locations/'.$other->locations()->firstOrFail()->id.'/hours', ['hours' => null])->assertNotFound();
    }

    public function test_any_time_lies_between_two_hours(): void
    {
        $offer = $this->makeOffer($this->brand);
        Sanctum::actingAs($this->brand->user);
        $day = ['starts_at' => now()->addDays(9)->toDateString(), 'any_time' => true, 'capacity' => 2];
        $url = "/api/v1/house/invitations/{$offer->code}/slots";
        $slot = collect($this->postJson($url, $day + ['any_from' => '10:00', 'any_until' => '18:00'])->assertCreated()->json('slots'))->firstWhere('any_from', '10:00');
        $this->assertSame('18:00', $slot['any_until']);
        $this->assertSame('any time between 10:00 and 18:00', OfferSlot::query()->findOrFail($slot['id'])->anyTimeWords());
        // One without the other, or the same twice, is no time; with a time of its own there is none.
        $this->postJson($url, $day + ['any_from' => '10:00'])->assertStatus(422);
        $this->postJson($url, $day + ['any_from' => '10:00', 'any_until' => '10:00'])->assertStatus(422);
        $timed = $this->putJson('/api/v1/house/slots/'.$slot['id'], ['starts_at' => now()->addDays(9)->setTime(12, 0)->toIso8601String(), 'capacity' => 2, 'any_from' => '10:00', 'any_until' => '18:00'])->assertOk();
        $this->assertNull(collect($timed->json('slots'))->firstWhere('id', $slot['id'])['any_from']);
    }
}
