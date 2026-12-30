<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\BrandProfile;
use App\Models\Location;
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

    public function test_an_address_that_changes_asks_those_booked_there(): void
    {
        $this->getJson('/api/v1/house/locations/search?q=rua');
        $offer = $this->makeOffer($this->brand);
        $place = $this->brand->locations()->first();
        $offer->forceFill(['location_mode' => 'specific'])->save();
        $offer->locations()->delete();
        $offer->locations()->create(['brand_location_id' => $place->id]);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 5, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        [$agrees, $keeps, $asks] = [$this->makeInfluencer(), $this->makeInfluencer(), $this->makeInfluencer()];
        $a = $machine->accept($machine->request($agrees, $offer, $slot, null, 1, $place->id), $this->brand->user);
        $k = $machine->accept($machine->request($keeps, $offer, $slot, null, 1, $place->id), $this->brand->user);
        $r = $machine->request($asks, $offer, $slot, null, 1, $place->id);
        $was = $place->formatted_address;

        $this->patchJson("/api/v1/house/locations/{$place->id}", ['place_id' => '111'])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Rua Augusta 100, Lisbon');
        // The invitation has the new address, a request goes on there, a booking keeps the old one until they agree.
        $this->assertSame($place->id, $offer->fresh()->eligibleLocations()->sole()->id);
        $this->assertSame($place->id, (int) $r->fresh()->brand_location_id);
        $this->assertSame($was, $a->fresh()->location->formatted_address);

        Sanctum::actingAs($agrees->user);
        $this->getJson("/api/v1/collaborations/{$a->code}")->assertOk()->assertJsonPath('terms_change.changed', ['location'])
            ->assertJsonPath('terms_change.location.label', 'Rua Augusta 100, Lisbon');
        $this->postJson("/api/v1/collaborations/{$a->code}/terms", ['accept' => true])->assertOk()->assertJsonPath('location.label', 'Rua Augusta 100, Lisbon')->assertJsonPath('terms_change', null);
        $this->assertArrayNotHasKey('location_id', $a->fresh()->terms);
        Sanctum::actingAs($keeps->user);
        $this->postJson("/api/v1/collaborations/{$k->code}/terms", ['accept' => false])->assertOk();
        $this->assertSame($was, $k->fresh()->location->formatted_address);
    }

    public function test_an_unanswered_address_outlives_another_change_of_the_invitation(): void
    {
        $this->getJson('/api/v1/house/locations/search?q=rua');
        $offer = $this->makeOffer($this->brand);
        $place = $this->brand->locations()->first();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 5, 'party_size_max' => 1]);
        $machine = app(CollaborationMachine::class);
        $c = $machine->accept($machine->request($this->makeInfluencer(), $offer, $slot, null, 1, $place->id), $this->brand->user);
        $this->patchJson("/api/v1/house/locations/{$place->id}", ['place_id' => '111'])->assertOk();
        $offer->forceFill(['brand_brief' => 'Show the new kitchen as well, please.'])->save();
        $machine->termsChanged($offer->fresh(), $this->brand->user);
        $this->assertSame($place->id, $c->fresh()->terms_proposed['location_id']);
        $this->assertSame('Show the new kitchen as well, please.', $c->fresh()->terms_proposed['brief']);
        // Changed back: the address alone is still asked.
        $offer->forceFill(['brand_brief' => $c->fresh()->terms['brief']])->save();
        $machine->termsChanged($offer->fresh(), $this->brand->user);
        $this->assertSame($place->id, $c->fresh()->terms_proposed['location_id']);
    }

    public function test_a_location_in_use_goes_once_another_takes_its_place(): void
    {
        $other = $this->brand->locations()->create(['formatted_address' => 'Second', 'latitude' => 1, 'longitude' => 1, 'provider' => 'locationiq']);
        $offer = $this->makeOffer($this->brand);
        $place = $this->brand->locations()->orderBy('id')->first();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $c = $machine->accept($machine->request($this->makeInfluencer(), $offer, $slot, null, 1, $place->id), $this->brand->user);

        $this->deleteJson("/api/v1/house/locations/{$place->id}")->assertStatus(422);
        $this->deleteJson("/api/v1/house/locations/{$place->id}", ['instead' => 999999])->assertStatus(422);
        $this->deleteJson("/api/v1/house/locations/{$place->id}", ['instead' => $other->id])->assertOk()->assertJsonCount(1, 'data');
        $this->assertTrue($place->fresh()->one_off);
        $this->assertSame($place->id, (int) $c->fresh()->brand_location_id);
        $this->assertSame($other->id, $c->fresh()->terms_proposed['location_id']);
        $this->assertTrue($c->fresh()->terms_proposed_at !== null);
    }

    public function test_a_brand_without_a_place_names_cities_and_nobody_scans(): void
    {
        $riga = Location::query()->create(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'latitude' => 56.9496, 'longitude' => 24.1052]);
        $this->getJson('/api/v1/house/locations/cities?q=rig')->assertOk()->assertJsonPath('data.0.id', $riga->id);
        $offer = $this->makeOffer($this->brand);
        $this->postJson('/api/v1/house/locations', ['city_id' => $riga->id, 'radius_km' => 50])->assertStatus(422)->assertJsonValidationErrors('location');
        $offer->forceFill(['status' => 'inactive'])->save();
        $offer->locations()->delete();
        $this->postJson('/api/v1/house/locations', ['city_id' => $riga->id, 'radius_km' => 7])->assertStatus(422);
        $this->postJson('/api/v1/house/locations', ['city_id' => $riga->id, 'radius_km' => 50])->assertOk()
            ->assertJsonPath('remote', true)->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Remote · Riga')->assertJsonPath('data.0.radius_km', 50);

        $offer->forceFill(['status' => 'active', 'location_mode' => 'all'])->save();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->endOfDay(), 'any_time' => true, 'capacity' => 2, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $creator = $this->makeInfluencer();
        $c = $machine->accept($machine->request($creator, $offer->fresh(), $slot, null, 1), $this->brand->user);
        $this->travelTo($slot->starts_at->copy()->setTime(10, 0));
        $this->assertNotContains('check_in', $c->fresh()->availableActionsFor($this->brand->user));

        Sanctum::actingAs($creator->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertOk()->assertJsonPath('remote', true)->assertJsonPath('location.label', 'Remote');
        $this->assertNotContains('pass', $c->fresh()->availableActionsFor($creator->user));
        $this->postJson("/api/v1/collaborations/{$c->code}/start")->assertOk()->assertJsonPath('status', 'checked_in');
        $this->postJson("/api/v1/collaborations/{$c->code}/start")->assertStatus(409);

        // The brand says it did not happen; the creator may object.
        Sanctum::actingAs($this->brand->user);
        $this->assertContains('not_arrived', $c->fresh()->availableActionsFor($this->brand->user));
        $this->assertTrue(Collaboration::query()->waitingFor($this->brand->user)->whereKey($c->id)->exists());
        $this->postJson("/api/v1/collaborations/{$c->code}/arrival", ['came' => false])->assertOk()->assertJsonPath('status', 'no_show');
        $this->assertContains('object', $c->fresh()->availableActionsFor($creator->user));
    }

    public function test_the_brand_confirms_a_start_once(): void
    {
        $riga = Location::query()->create(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'latitude' => 56.9496, 'longitude' => 24.1052]);
        $this->brand->locations()->delete();
        $this->postJson('/api/v1/house/locations', ['city_id' => $riga->id, 'radius_km' => 25])->assertOk();
        $offer = $this->makeOffer($this->brand->fresh());
        $offer->locations()->delete();
        $offer->forceFill(['location_mode' => 'all'])->save();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->endOfDay(), 'any_time' => true, 'capacity' => 2, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $creator = $this->makeInfluencer();
        $c = $machine->accept($machine->request($creator, $offer->fresh(), $slot, null, 1), $this->brand->user);
        $this->travelTo($slot->starts_at->copy()->setTime(10, 0));
        $machine->start($c, $creator->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/arrival", ['came' => true])->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertNotContains('arrived', $c->fresh()->availableActionsFor($this->brand->user));
        $this->assertFalse(Collaboration::query()->waitingFor($this->brand->user)->whereKey($c->id)->exists());
    }
}
