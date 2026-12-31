<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Gifts, walk-ins, asking again, exact content and who fits (user decisions 2026-12-30). */
class GiftsAndWalkInsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0));
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
        $this->machine = app(CollaborationMachine::class);
    }

    private function slot(Offer $offer, array $with = []): OfferSlot
    {
        return OfferSlot::query()->create($with + ['offer_id' => $offer->id, 'starts_at' => now()->addDays(5), 'capacity' => 5, 'party_size_max' => 3]);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function told(User $user, string $type): int
    {
        return AppNotification::query()->where('user_id', $user->id)->where('type', "v2_{$type}")->count();
    }

    /** Published through the API, as the builder does. */
    private function publish(array $with): \Illuminate\Testing\TestResponse
    {
        Cache::put('house-cover:test-cover', ['brand' => $this->brand->id, 'path' => 'storage/campaigns/test-cover.webp'], now()->addDay());

        return $this->as($this->brand->user)->postJson('/api/v1/house/invitations', $with + [
            'cover' => 'test-cover', 'title' => 'A box from the harbour', 'rewards' => [['type' => 'product', 'details' => 'Smoked fish, sea salt and olive oil.']],
            'slots' => [['starts_at' => now()->addDays(20)->setTime(23, 59)->toIso8601String(), 'any_time' => true, 'capacity' => 3]],
        ]);
    }

    public function test_a_gift_by_post_from_the_request_to_the_doorstep(): void
    {
        $made = $this->publish(['collaboration_type' => 'gift', 'gift_by' => 'post'])->assertCreated()->assertJsonPath('gift.by', 'post')->json();

        $code = $this->as($this->creator->user)->postJson("/api/v1/invitations/{$made['code']}/requests", ['slot_id' => $made['slots'][0]['id']])->assertCreated()
            ->assertJsonPath('status', 'requested')->assertJsonPath('location', null)->json('code');
        $url = "/api/v1/collaborations/{$code}";
        $address = ['name' => 'Mia Fernandes', 'line1' => 'Rua Garrett 1', 'postal_code' => '1200-203', 'city' => 'Lisbon', 'country' => 'Portugal'];
        // Only once the brand has said yes.
        $this->putJson("{$url}/gift/address", $address)->assertStatus(409);
        $this->as($this->brand->user)->postJson("{$url}/accept")->assertOk()->assertJsonPath('gift.address', null);
        $this->postJson("{$url}/gift/sent")->assertStatus(409);

        $this->as($this->creator->user)->getJson($url)->assertJsonPath('available_actions', fn ($a) => in_array('give_address', $a, true) && ! in_array('received', $a, true));
        $this->putJson("{$url}/gift/address", ['name' => 'Mia'])->assertStatus(422);
        $this->putJson("{$url}/gift/address", $address)->assertOk();
        // Not readable in the database, and not for anybody else.
        $this->assertStringNotContainsString('Garrett', (string) DB::table('collaborations')->where('code', $code)->value('gift_address'));
        $this->as($this->makeBrand()->user)->getJson($url)->assertStatus(404);
        $this->as($this->makeBrand()->user)->postJson("{$url}/gift/sent")->assertStatus(404);

        $this->as($this->brand->user)->getJson($url)->assertJsonPath('gift.address.line1', 'Rua Garrett 1')->assertJsonPath('available_actions', fn ($a) => in_array('gift_sent', $a, true));
        $this->postJson("{$url}/gift/sent", ['note' => 'Track it: PT123'])->assertOk()->assertJsonPath('gift.note', 'Track it: PT123');
        $this->postJson("{$url}/cancel")->assertStatus(422);

        $this->as($this->creator->user)->postJson("{$url}/gift/received")->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('available_actions', fn ($a) => ! in_array('rate', $a, true));
        // It earns nobody a status, and nobody rates it.
        $this->assertSame(0, Reputation::forCreator($this->creator->fresh())['completed']);
        $this->postJson("{$url}/rating", ['stars' => 5])->assertStatus(409);

        // The address goes 30 days later.
        $this->artisan('collaborations:sweep');
        $this->assertNotNull(Collaboration::query()->where('code', $code)->sole()->gift_address);
        $this->travel(31)->days();
        $this->artisan('collaborations:sweep');
        $this->assertNull(Collaboration::query()->where('code', $code)->sole()->gift_address);
    }

    public function test_a_code_goes_to_whoever_asks_first_and_stays_hidden_until_then(): void
    {
        $made = $this->publish(['collaboration_type' => 'gift', 'gift_by' => 'code', 'gift_first_come' => true, 'gift_details' => 'HARBOUR-10'])->assertCreated()->json();
        $this->as($this->creator->user)->getJson("/api/v1/invitations/{$made['code']}")->assertOk()->assertJsonPath('gift.first_come', true)->assertDontSee('HARBOUR-10');
        $c = $this->postJson("/api/v1/invitations/{$made['code']}/requests", ['slot_id' => $made['slots'][0]['id']])->assertCreated()->assertJsonPath('status', 'confirmed')->assertSee('HARBOUR-10')->json('code');

        // A mistake in the code is put right for those who have it, without asking them.
        $this->as($this->brand->user)->patchJson("/api/v1/house/invitations/{$made['code']}", ['gift_details' => 'HARBOUR-15'])->assertOk();
        $this->as($this->creator->user)->getJson("/api/v1/collaborations/{$c}")->assertSee('HARBOUR-15')->assertJsonPath('terms_change', null);
        // Asked once whether it has arrived, then it completes by itself.
        $this->assertSame(0, $this->told($this->creator->user, 'gift_arrived_reminder'));
        $this->machine->sweep(now()->addDays(31));
        $this->assertSame(Status::Completed, Collaboration::query()->where('code', $c)->sole()->status);
    }

    public function test_a_gift_without_an_address_is_reminded_and_then_goes_to_somebody_else(): void
    {
        $made = $this->publish(['collaboration_type' => 'gift', 'gift_by' => 'post', 'gift_first_come' => true])->assertCreated()->json();
        $code = $this->as($this->creator->user)->postJson("/api/v1/invitations/{$made['code']}/requests", ['slot_id' => $made['slots'][0]['id']])->assertCreated()->json('code');
        foreach ([1, 3, 4, 6, 7] as $day) {
            $this->machine->sweep(now()->addDays($day));
        }
        $this->assertSame(2, $this->told($this->creator->user, 'gift_address_reminder'));
        $this->machine->sweep(now()->addDays(15));
        $this->assertSame(Status::Expired, Collaboration::query()->where('code', $code)->sole()->status);
    }

    public function test_a_walk_in_agrees_on_their_phone_and_is_in(): void
    {
        $offer = $this->makeOffer($this->brand);
        $this->slot($offer);
        $card = $this->creator->user->code;
        $this->as($this->brand->user)->getJson("/api/v1/house/scan/{$card}")->assertOk()->assertJsonPath('bookings', [])->assertJsonPath('invitations.0.code', $offer->code);
        $code = $this->postJson('/api/v1/house/scan/walk-in', ['invitation' => $offer->code, 'card' => $card])->assertCreated()->assertJsonPath('status', 'requested')->assertJsonPath('walk_in', true)->json('code');
        // Another brand can't do that with this one's invitation.
        $this->as($this->makeBrand()->user)->postJson('/api/v1/house/scan/walk-in', ['invitation' => $offer->code, 'card' => $card])->assertStatus(422);

        $this->as($this->creator->user)->getJson('/api/v1/me/card/walk-in')->assertOk()->assertJsonPath('booking.code', $code);
        $this->postJson("/api/v1/collaborations/{$code}/accept")->assertOk()->assertJsonPath('status', 'checked_in');
        $this->getJson('/api/v1/me/card/walk-in')->assertOk()->assertJsonPath('booking', null);
        // Their date is in no list of the invitation.
        $this->assertSame(1, $offer->fresh()->bookingSlots()->count());

        // Not answered within two hours: nothing happened.
        $late = $this->machine->walkIn($this->brand->user, $other = $this->makeInfluencer(), $offer->fresh(), $other->user->code);
        $this->machine->sweep(now()->addHours(3));
        $this->assertSame(Status::Expired, $late->fresh()->status);
    }

    public function test_a_booking_for_another_day_or_a_request_is_let_in_today(): void
    {
        $offer = $this->makeOffer($this->brand);
        $slot = $this->slot($offer);
        $booked = $this->machine->accept($this->machine->request($this->creator, $offer, $slot), $this->brand->user);
        $asked = $this->machine->request($asks = $this->makeInfluencer(), $offer, $slot);
        foreach ([[$booked, $this->creator], [$asked, $asks]] as [$c, $who]) {
            $card = $who->user->code;
            $this->as($this->brand->user)->getJson("/api/v1/house/scan/{$card}")->assertOk()->assertJsonPath('others.0.code', $c->code);
            $this->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $card])->assertStatus(422);
            $this->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $card, 'today' => true])->assertOk()->assertJsonPath('status', 'checked_in');
            $this->assertTrue($c->fresh()->isVisitDay());
        }
        $this->assertSame(0, $slot->fresh()->activeCount(), 'the places are free again');
        // What they are in the middle of is not offered as a walk-in: it would be refused.
        $booked->fresh()->forceFill(['status' => Status::Delivered])->save();
        $this->getJson("/api/v1/house/scan/{$this->creator->user->code}")->assertOk()->assertJsonCount(0, 'invitations');
    }

    public function test_the_brand_completes_at_any_moment_after_the_check_in(): void
    {
        $c = $this->machine->accept($this->machine->request($this->creator, $offer = $this->makeOffer($this->brand), $this->slot($offer)), $this->brand->user);
        $url = "/api/v1/collaborations/{$c->code}/complete";
        $this->as($this->brand->user)->postJson($url)->assertStatus(409);
        $c->forceFill(['status' => Status::CheckedIn, 'checked_in_at' => now()])->save();
        $this->as($this->creator->user)->postJson($url)->assertStatus(403);
        $this->as($this->brand->user)->postJson($url)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('available_actions', fn ($a) => in_array('rate', $a, true));
    }

    public function test_asking_again_goes_by_how_it_went_before(): void
    {
        $offer = $this->makeOffer($this->brand);
        $slot = $this->slot($offer, ['instant_book' => true]);
        $ask = fn () => $this->as($this->creator->user)->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->json('ask');
        $past = function (Status $status, array $with = []) use ($offer, $slot) {
            Collaboration::query()->where('offer_id', $offer->id)->delete();

            return Collaboration::query()->create($with + ['offer_id' => $offer->id, 'offer_slot_id' => $slot->id, 'influencer_profile_id' => $this->creator->id, 'brand_profile_id' => $this->brand->id, 'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1]);
        };

        // It simply ran out, or was cancelled in time: as if it were the first time.
        foreach ([Status::Expired, Status::Cancelled] as $status) {
            $past($status, ['cancelled_by' => 'influencer']);
            $this->assertSame('fresh', $ask());
        }
        foreach ([[Status::Declined, []], [Status::NoShow, []], [Status::Cancelled, ['cancelled_by' => 'influencer', 'late_cancel' => true]]] as [$status, $with]) {
            $past($status, $with);
            $this->assertSame('by_request', $ask());
        }
        // Not at once, although the date is, and the brand is told why.
        $code = $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->assertJsonPath('status', 'requested')->json('code');
        $this->as($this->brand->user)->getJson("/api/v1/collaborations/{$code}")->assertJsonPath('asked_before', 'late_cancel');
        $this->as($this->creator->user)->getJson("/api/v1/collaborations/{$code}")->assertJsonPath('asked_before', null);

        // Two noes are the end of it; who has been there comes back only if the brand allows it.
        $past(Status::Declined);
        Collaboration::query()->create(['offer_id' => $offer->id, 'offer_slot_id' => $slot->id, 'influencer_profile_id' => $this->creator->id, 'brand_profile_id' => $this->brand->id, 'status' => Status::Declined, 'initiated_by' => 'influencer', 'party_size' => 1]);
        $this->assertSame('over', $ask());
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertStatus(422);
        $past(Status::Completed);
        $this->assertSame('over', $ask());
        $offer->forceFill(['repeat_allowed' => true])->save();
        $this->assertSame('repeat', $ask());
    }

    public function test_three_overdue_deliveries_stop_new_requests(): void
    {
        foreach (range(1, 3) as $i) {
            $offer = $this->makeOffer($this->brand);
            Collaboration::query()->create(['offer_id' => $offer->id, 'offer_slot_id' => $this->slot($offer, ['starts_at' => now()->subDays(40)])->id, 'influencer_profile_id' => $this->creator->id, 'brand_profile_id' => $this->brand->id, 'status' => Status::CheckedIn, 'initiated_by' => 'influencer', 'party_size' => 1])
                ->forceFill(['checked_in_at' => now()->subDays(40), 'deliver_by' => now()->subDays($i), 'deliver_overdue_at' => now()])->save();
        }
        $new = $this->makeOffer($this->makeBrand());
        $ask = ['slot_id' => $this->slot($new)->id];
        $url = "/api/v1/invitations/{$new->code}/requests";
        $this->as($this->creator->user)->postJson($url, $ask)->assertStatus(422)->assertJsonPath('error.code', 'too_much_overdue');
        Collaboration::query()->where('influencer_profile_id', $this->creator->id)->orderBy('id')->first()->forceFill(['status' => Status::Delivered, 'delivered_at' => now()])->save();
        $this->postJson($url, $ask)->assertCreated();
    }

    public function test_exact_content_languages_an_address_of_its_own_and_those_invited_at_once(): void
    {
        ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
        $options = $this->as($this->brand->user)->getJson('/api/v1/house/options')->assertOk()->json();
        $this->assertSame(['videos', 'posts', 'live'], array_column($options['content'], 'kind'));
        $made = $this->publish([
            'collaboration_type' => 'review', 'title' => 'Dinner on the terrace', 'languages' => ['pt', 'en'],
            'content' => [['platform' => 'instagram', 'format' => 'story', 'count' => 3], ['platform' => 'instagram', 'format' => 'reel', 'count' => 1]],
            'slots' => [['starts_at' => now()->addDays(6)->toIso8601String(), 'capacity' => 4]],
            'invite' => [$this->creator->user->username],
        ])->assertCreated()->assertJsonPath('content_summary', '1 Reel, 3 Stories')->json();
        $this->assertSame(1, Collaboration::query()->where('influencer_profile_id', $this->creator->id)->where('initiated_by', 'brand')->count());
        $this->publish(['collaboration_type' => 'review', 'content' => [['platform' => 'x', 'format' => 'reel', 'count' => 1]]])->assertStatus(422);

        // A creator opens it: one more has seen it. The brand and the same creator again count for nothing.
        $page = fn () => $this->as($this->brand->user)->getJson("/api/v1/house/invitations/{$made['code']}")->assertOk()->json('reach');
        $this->assertSame(0, $page()['seen']);
        $this->as($this->creator->user)->getJson("/api/v1/invitations/{$made['code']}")->assertOk();
        $this->getJson("/api/v1/invitations/{$made['code']}")->assertOk();
        $this->assertSame(1, $page()['seen']);

        // Changing what is wanted asks those who are booked.
        $c = Collaboration::query()->where('influencer_profile_id', $this->creator->id)->sole();
        $this->machine->accept($c, $this->creator->user);
        $this->as($this->brand->user)->patchJson("/api/v1/house/invitations/{$made['code']}", ['content' => [['platform' => null, 'format' => 'short_video', 'count' => 2]]])->assertOk();
        $this->as($this->creator->user)->getJson("/api/v1/collaborations/{$c->code}")->assertJsonPath('offer.content_summary', '1 Reel, 3 Stories')->assertJsonPath('terms_change.content_summary', '2 short videos');

        // An address for one invitation goes into no list of the brand's places.
        $own = BrandLocation::forceCreate(['brand_profile_id' => $this->brand->id, 'formatted_address' => 'Pier 4, Cascais', 'latitude' => 38.69, 'longitude' => -9.42, 'one_off' => true]);
        $this->assertNotContains($own->id, $this->brand->fresh()->locations()->pluck('id')->all());
    }

    public function test_a_draft_says_how_many_fit_and_what_would_help_most(): void
    {
        $this->creator->forceFill(['languages' => ['pt']])->save();
        foreach (range(1, 3) as $i) {
            $this->makeInfluencer()->forceFill(['languages' => ['lv']])->save();
        }
        $url = '/api/v1/house/reach';
        $this->as($this->brand->user)->postJson($url, [])->assertOk()->assertJsonPath('count', 4)->assertJsonPath('best', null);
        $this->postJson($url, ['languages' => ['pt']])->assertOk()->assertJsonPath('count', 1)->assertJsonPath('best.words', 'With Latvian too it would be 4.')->assertJsonPath('best.value', 'lv');
        $this->postJson("{$url}/creators", ['languages' => ['pt'], 'location_ids' => []])->assertOk()->assertJsonPath('data.*.username', [$this->creator->user->username]);
        $this->as($this->creator->user)->postJson($url, [])->assertStatus(403);
    }

    public function test_the_suggested_creators_nearby_come_first(): void
    {
        $place = BrandLocation::forceCreate(['brand_profile_id' => $this->brand->id, 'formatted_address' => 'Rua do Porto 12, Lisbon', 'latitude' => 38.7, 'longitude' => -9.13]);
        $far = $this->makeInfluencer();
        foreach ([[$far, 'Riga', 56.95, 24.1], [$this->creator, 'Lisbon', 38.72, -9.14]] as [$who, $name, $lat, $lng]) {
            $city = DB::table('locations')->insertGetId(['name' => $name, 'country' => 'Somewhere', 'country_code' => 'XX', 'latitude' => $lat, 'longitude' => $lng]);
            $who->locations()->forceCreate(['location_id' => $city, 'sort_order' => 0]);
        }
        $this->as($this->brand->user)->postJson('/api/v1/house/reach/creators', ['location_ids' => [$place->id]])->assertOk()
            ->assertJsonPath('data.0.city', 'Lisbon')->assertJsonPath('data.1.city', 'Riga');
    }

    public function test_everybody_may_read_a_past_collaboration_and_nothing_private(): void
    {
        $offer = $this->makeOffer($this->brand);
        $c = $this->machine->accept($this->machine->request($this->creator, $offer, $this->slot($offer)), $this->brand->user);
        $this->app['auth']->forgetGuards();
        $url = "/api/v1/past/{$c->code}";
        $this->getJson($url)->assertStatus(404);
        $c->forceFill(['status' => Status::Completed, 'checked_in_at' => now(), 'completed_at' => now(), 'delivery_note' => 'A private word', 'delivery_url' => 'https://instagram.com/p/secret', 'brand_rates_creator' => true, 'brand_stars' => 2, 'brand_comment' => 'Came late'])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('mine', false)->assertJsonPath('brand.username', $this->brand->user->username)->assertJsonPath('creator.username', $this->creator->user->username)
            ->assertJsonPath('invitation', $offer->code)->assertDontSee('secret')->assertDontSee('private')->assertDontSee('Came late');
        $this->creator->user->forceFill(['paused_at' => now()])->save();
        $this->getJson($url)->assertStatus(403)->assertJsonPath('error.code', 'profile_unavailable');
    }
}
