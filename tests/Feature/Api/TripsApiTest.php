<?php

namespace Tests\Feature\Api;

use App\Domain\Billing\Plan;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Trips, a place for tonight, and the creators a brand has saved (user decisions 2026-12-25). */
class TripsApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $london;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        // A Monday, six in the evening in London.
        $this->travelTo('2027-01-11 18:00:00');
        $this->london = $this->makeBrand();
        $this->london->locations()->update(['city' => 'London', 'timezone' => 'Europe/London']);
    }

    private function city(string $name, float $latitude, float $longitude): int
    {
        return (int) (DB::table('locations')->where('name', $name)->value('id')
            ?? DB::table('locations')->insertGetId(['name' => $name, 'country' => 'Somewhere', 'country_code' => 'XX', 'latitude' => $latitude, 'longitude' => $longitude]));
    }

    private function creator(string $home = 'London', string $status = 'member'): InfluencerProfile
    {
        $places = ['London' => [51.5, -0.12], 'Lisbon' => [38.72, -9.14]];
        $p = $this->makeInfluencer();
        $p->niches()->create(['content_niche_id' => $this->niche()->id]);
        $p->locations()->forceCreate(['location_id' => $this->city($home, ...$places[$home]), 'sort_order' => 0]);
        $p->forceFill(['status_override' => $status === 'member' ? null : $status])->save();
        Reputation::forCreator($p);

        return $p->fresh();
    }

    private function niche(): ContentNiche
    {
        return ContentNiche::query()->firstOrCreate(['slug' => 'food'], ['name' => 'Food', 'sort_order' => 1]);
    }

    private function invitation(BrandProfile $brand, string $day = '2027-01-20 19:00', array $attributes = []): Offer
    {
        $offer = $this->makeOffer($brand, ['visit_window_start' => substr($day, 0, 10), 'visit_window_end' => substr($day, 0, 10)] + $attributes);
        $offer->platforms()->create(['platform' => 'instagram']);
        $offer->campaign->niches()->create(['content_niche_id' => $this->niche()->id]);
        OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => $day, 'capacity' => 3, 'party_size_max' => 2]);

        return $offer->fresh();
    }

    // ---- trips -------------------------------------------------------

    public function test_a_creator_adds_changes_and_removes_trips(): void
    {
        $mia = $this->creator('Lisbon');
        Sanctum::actingAs($mia->user);
        $london = $this->city('London', 51.5, -0.12);
        $lisbon = $this->city('Lisbon', 38.72, -9.14);
        $this->postJson('/api/v1/trips', ['city_id' => $london, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-05'])->assertOk();
        $list = $this->postJson('/api/v1/trips', ['city_id' => $london, 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-22'])->assertOk()
            ->assertJsonPath('max', 10)->assertJsonCount(2, 'data')->assertJsonPath('data.0.city', 'London')->assertJsonPath('data.0.starts_on', '2027-01-18')->json('data');

        foreach ([
            [['starts_on' => '2027-01-01', 'ends_on' => '2027-01-03'], 'starts_on'],
            [['starts_on' => '2027-03-05', 'ends_on' => '2027-03-01'], 'ends_on'],
            [['starts_on' => '2028-03-05', 'ends_on' => '2028-03-07'], 'starts_on'],
            [['starts_on' => '2027-03-01', 'ends_on' => '2027-07-01'], 'ends_on'],
            [['starts_on' => '2027-01-21', 'ends_on' => '2027-01-25'], 'starts_on'],
        ] as [$days, $field]) {
            $this->postJson('/api/v1/trips', ['city_id' => $lisbon] + $days)->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->postJson('/api/v1/trips', ['city_id' => 999999, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-02'])->assertStatus(422)->assertJsonValidationErrors('city_id');
        // On the day one ends the next may begin.
        $this->putJson("/api/v1/trips/{$list[0]['id']}", ['city_id' => $lisbon, 'starts_on' => '2027-01-28', 'ends_on' => '2027-02-01'])->assertOk()->assertJsonPath('data.0.city', 'Lisbon')->assertJsonPath('data.0.ends_on', '2027-02-01');

        $this->getJson("/api/v1/profiles/{$mia->user->username}")->assertOk()->assertJsonCount(2, 'trips')->assertJsonPath('trips.0.city', 'Lisbon');
        $other = $this->creator();
        Sanctum::actingAs($other->user);
        $this->deleteJson("/api/v1/trips/{$list[0]['id']}")->assertNotFound();
        $this->putJson("/api/v1/trips/{$list[0]['id']}", ['city_id' => $lisbon, 'starts_on' => '2027-01-28', 'ends_on' => '2027-02-01'])->assertNotFound();
        Sanctum::actingAs($mia->user);
        $this->deleteJson("/api/v1/trips/{$list[0]['id']}")->assertOk()->assertJsonCount(1, 'data');

        // Over is over.
        $this->travelTo('2027-02-06 12:00:00');
        $this->getJson('/api/v1/trips')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/profiles/{$mia->user->username}")->assertOk()->assertJsonCount(0, 'trips');
        Sanctum::actingAs($this->london->user);
        $this->getJson('/api/v1/trips')->assertForbidden();
    }

    public function test_a_trip_shows_what_is_open_there_on_those_days(): void
    {
        $mia = $this->creator('Lisbon');
        $during = $this->invitation($this->london, '2027-01-20 19:00');
        $after = $this->invitation($this->london, '2027-01-28 19:00');
        $porto = $this->makeBrand();
        $porto->locations()->update(['latitude' => 41.15, 'longitude' => -8.61, 'city' => 'Porto']);
        $this->invitation($porto, '2027-01-20 19:00');
        Sanctum::actingAs($mia->user);
        $trip = $this->postJson('/api/v1/trips', ['city_id' => $this->city('London', 51.5, -0.12), 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-22'])->json('data.0.id');

        $this->assertSame([$during->code], $this->getJson("/api/v1/invitations?trip={$trip}")->assertOk()->json('data.*.code'));
        $this->assertCount(3, $this->getJson('/api/v1/invitations')->json('data'));
        $this->getJson('/api/v1/invitations?trip=999999')->assertNotFound();

        // And they hear about a new one there, although they live elsewhere.
        DB::table('app_notifications')->delete();
        $this->travel(11)->minutes();
        $this->artisan('invitations:announce')->assertSuccessful();
        $told = AppNotification::query()->where('user_id', $mia->user_id)->where('type', 'new_invitation')->get();
        $this->assertSame(["/discover/{$during->code}"], $told->pluck('url')->all());
        $this->assertStringContainsString('On your trip', (string) $told->first()->body);
        $this->assertNotContains("/discover/{$after->code}", $told->pluck('url')->all());
    }

    public function test_brands_see_who_is_coming_to_their_city(): void
    {
        [$mia, $leo, $ana] = [$this->creator('Lisbon'), $this->creator('Lisbon'), $this->creator('London')];
        $london = $this->city('London', 51.5, -0.12);
        $mia->trips()->create(['location_id' => $london, 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-22']);
        $leo->trips()->create(['location_id' => $this->city('Lisbon', 38.72, -9.14), 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-22']);
        $offer = $this->invitation($this->london, '2027-01-20 19:00');
        Sanctum::actingAs($this->london->user);

        $all = $this->getJson('/api/v1/house/club')->assertOk()->assertJsonPath('meta.coming', 1)->assertJsonCount(3, 'data')->json('data');
        $trips = collect($all)->mapWithKeys(fn ($p) => [$p['username'] => $p['trip']['city'] ?? null])->all();
        $this->assertSame('London', $trips[$mia->user->username]);
        $this->assertNull($trips[$leo->user->username], 'he goes somewhere else');
        $this->assertSame([$mia->user->username], $this->getJson('/api/v1/house/club?coming=true')->assertOk()->json('data.*.username'));

        // Suggested before somebody who is as well known but never there.
        $suggested = $this->getJson("/api/v1/house/invitations/{$offer->code}/suggestions")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$mia->user->username, $ana->user->username], array_slice(array_column($suggested, 'username'), 0, 2));
        $this->assertSame('London', collect($suggested)->firstWhere('username', $mia->user->username)['trip']['city']);
        $this->assertNull(collect($suggested)->firstWhere('username', $ana->user->username)['trip']);
    }

    // ---- tonight -----------------------------------------------------

    public function test_a_free_place_for_tonight_is_booked_at_once_and_reaches_who_is_near(): void
    {
        $offer = $this->invitation($this->london, '2027-01-20 19:00');
        $home = $this->creator('London', 'club');
        $away = $this->creator('London');
        $away->trips()->create(['location_id' => $this->city('Lisbon', 38.72, -9.14), 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-13']);
        $visiting = $this->creator('Lisbon');
        $visiting->trips()->create(['location_id' => $this->city('London', 51.5, -0.12), 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-13']);
        $far = $this->creator('Lisbon');
        $quiet = $this->creator('London');
        $quiet->user->forceFill(['notification_settings' => ['tonight' => ['push' => false, 'email' => false]]])->save();

        Sanctum::actingAs($this->london->user);
        $place = $this->london->locations()->first();
        $this->postJson("/api/v1/house/invitations/{$offer->code}/tonight", ['starts_at' => '2027-01-12T20:00:00+00:00', 'capacity' => 1])->assertStatus(422)->assertJsonPath('error.code', 'not_today');
        $this->postJson("/api/v1/house/invitations/{$offer->code}/tonight", ['starts_at' => '2027-01-11T17:00:00+00:00', 'capacity' => 1])->assertStatus(422);
        $made = $this->postJson("/api/v1/house/invitations/{$offer->code}/tonight", ['starts_at' => '2027-01-11T20:30:00+00:00', 'capacity' => 1])->assertCreated()
            ->assertJsonPath('invitation.slots.0.tonight', true)->assertJsonPath('invitation.slots.0.location_id', $place->id)->assertJsonPath('told', 3)->json();
        $rows = AppNotification::query()->where('type', 'tonight')->get();
        $this->assertEqualsCanonicalizing([$home->user_id, $visiting->user_id, $quiet->user_id], $rows->pluck('user_id')->all());
        $this->assertSame($this->london->business_name.' has a free place tonight', $rows->first()->title);
        $this->assertStringContainsString('20:30 · London', (string) $rows->first()->body);
        $this->assertNotContains($far->user_id, $rows->pluck('user_id')->all());

        // Booked without waiting for an answer, although the invitation itself isn't Instant Book.
        Sanctum::actingAs($visiting->user);
        $slot = $made['invitation']['slots'][0]['id'];
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->assertJsonPath('slots.0.tonight', true)->assertJsonPath('slots.0.instant_book', true);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot])->assertCreated()->assertJsonPath('status', 'confirmed')->assertJsonPath('slot.tonight', true)->assertJsonPath('location.id', $place->id);
        Sanctum::actingAs($home->user);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot])->assertCreated()->assertJsonPath('status', 'waitlisted');
    }

    public function test_tonight_never_tells_anybody_late_or_all_the_time(): void
    {
        $offer = $this->invitation($this->london, '2027-01-20 19:00');
        $creator = $this->creator();
        Sanctum::actingAs($this->london->user);
        $post = fn (string $at) => $this->postJson("/api/v1/house/invitations/{$offer->code}/tonight", ['starts_at' => $at, 'capacity' => 1])->assertCreated()->json('told');
        $this->assertSame([1, 1, 0], [$post('2027-01-11T20:00:00Z'), $post('2027-01-11T20:30:00Z'), $post('2027-01-11T21:00:00Z')], 'two a day');
        $this->travelTo('2027-01-13 22:05:00');
        $this->assertSame(0, $post('2027-01-13T23:30:00Z'), 'not after ten');
        $this->assertSame(2, AppNotification::query()->where('user_id', $creator->user_id)->where('type', 'tonight')->count());
    }

    public function test_tonight_needs_a_place_and_the_plan(): void
    {
        $second = $this->london->locations()->create(['formatted_address' => '2 Test Street', 'latitude' => 51.51, 'longitude' => -0.1, 'timezone' => 'Europe/London']);
        $offer = $this->invitation($this->london, '2027-01-20 19:00');
        Sanctum::actingAs($this->london->user);
        $url = "/api/v1/house/invitations/{$offer->code}/tonight";
        $this->postJson($url, ['starts_at' => '2027-01-11T20:00:00Z', 'capacity' => 1])->assertStatus(422)->assertJsonPath('error.code', 'missing_location');
        $this->postJson($url, ['starts_at' => '2027-01-11T20:00:00Z', 'capacity' => 1, 'location_id' => $second->id])->assertCreated();
        $foreign = $this->makeBrand();
        $this->postJson($url, ['starts_at' => '2027-01-11T20:00:00Z', 'capacity' => 1, 'location_id' => $foreign->locations()->first()->id])->assertStatus(422)->assertJsonPath('error.code', 'not_bookable');
        Sanctum::actingAs($foreign->user);
        $this->postJson($url, ['starts_at' => '2027-01-11T20:00:00Z', 'capacity' => 1])->assertNotFound();

        Plan::query()->get()->each(fn (Plan $p) => $p->forceFill(['features' => ['tonight' => ['on' => false, 'limit' => null]] + (array) $p->features])->save());
        Sanctum::actingAs($this->london->user);
        $this->postJson($url, ['starts_at' => '2027-01-11T21:00:00Z', 'capacity' => 1, 'location_id' => $second->id])->assertStatus(403)->assertJsonPath('error.context.feature', 'tonight');
    }

    // ---- saved -------------------------------------------------------

    public function test_a_brand_saves_creators_and_only_it_knows(): void
    {
        [$mia, $leo] = [$this->creator(), $this->creator()];
        Sanctum::actingAs($this->london->user);
        $this->putJson("/api/v1/house/saved/{$mia->user->username}")->assertOk()->assertExactJson(['saved' => true]);
        $this->putJson("/api/v1/house/saved/{$mia->user->username}")->assertOk();
        $this->putJson('/api/v1/house/saved/nobody-like-that')->assertNotFound();
        $this->putJson("/api/v1/house/saved/{$this->london->user->username}")->assertNotFound();
        $this->assertSame(1, DB::table('saved_creators')->count());
        $this->getJson('/api/v1/house/club')->assertOk()->assertJsonPath('meta.saved', 1);
        $this->assertSame([$mia->user->username], $this->getJson('/api/v1/house/club?saved=1')->json('data.*.username'));
        $this->getJson("/api/v1/profiles/{$mia->user->username}")->assertOk()->assertJsonPath('saved', true);
        $this->getJson("/api/v1/profiles/{$leo->user->username}")->assertOk()->assertJsonPath('saved', false);

        Sanctum::actingAs($this->makeBrand()->user);
        $this->getJson('/api/v1/house/club')->assertOk()->assertJsonPath('meta.saved', 0);
        $this->getJson("/api/v1/profiles/{$mia->user->username}")->assertOk()->assertJsonPath('saved', false);
        Sanctum::actingAs($leo->user);
        $this->getJson("/api/v1/profiles/{$mia->user->username}")->assertOk()->assertJsonPath('saved', null);
        $this->putJson("/api/v1/house/saved/{$mia->user->username}")->assertForbidden();
        $this->assertSame(0, AppNotification::query()->where('user_id', $mia->user_id)->count(), 'nobody is told');

        Sanctum::actingAs($this->london->user);
        $this->deleteJson("/api/v1/house/saved/{$mia->user->username}")->assertOk()->assertExactJson(['saved' => false]);
        $this->getJson('/api/v1/house/club?saved=1')->assertOk()->assertJsonCount(0, 'data');
    }

    // ---- others you might like ---------------------------------------

    public function test_up_to_three_others_after_a_no(): void
    {
        $mia = $this->creator();
        $offer = $this->invitation($this->london);
        $codes = [];
        foreach (range(1, 4) as $i) {
            $codes[] = $this->invitation($this->makeBrand())->code;
        }
        $far = $this->makeBrand();
        $far->locations()->update(['latitude' => 41.15, 'longitude' => -8.61]);
        $farCode = $this->invitation($far)->code;
        $this->invitation($this->london, attributes: ['min_followers' => 900000]);
        Sanctum::actingAs($mia->user);
        $url = "/api/v1/invitations/{$offer->code}/similar";
        $this->assertSame(array_reverse(array_slice($codes, 1)), $this->getJson($url)->assertOk()->json('data.*.code'), 'near it, the newest first');
        // One they have already asked for isn't news.
        app(CollaborationMachine::class)->request($mia, Offer::query()->where('code', $codes[3])->sole(), Offer::query()->where('code', $codes[3])->sole()->bookingSlots()->first());
        $this->assertSame([$codes[2], $codes[1], $codes[0]], $this->getJson($url)->json('data.*.code'));
        $this->assertNotContains($farCode, $this->getJson($url)->json('data.*.code'));
    }
}
