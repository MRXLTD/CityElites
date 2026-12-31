<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Membership\Setup;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class HouseApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private ContentNiche $niche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = $this->makeBrand();
        // A cover as POST /house/covers leaves it (that flow has its own test).
        Cache::put('house-cover:test-cover', ['brand' => $this->brand->id, 'path' => 'storage/campaigns/test-cover.webp'], now()->addDay());
        $this->creator = $this->makeInfluencer();
        $this->niche = ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
        // The creator matches what the builder publishes (niche, platform, reach).
        $this->creator->niches()->create(['content_niche_id' => $this->niche->id]);
    }

    private function asBrand(?BrandProfile $brand = null): static
    {
        Sanctum::actingAs(($brand ?? $this->brand)->user);

        return $this;
    }

    private function asCreator(): static
    {
        Sanctum::actingAs($this->creator->user);

        return $this;
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'cover' => 'test-cover',
            'title' => 'Chef tasting menu',
            'description' => str_repeat('A seven course tasting menu. ', 3),
            'brief' => str_repeat('One reel and three stories please. ', 2),
            'collaboration_type' => 'review',
            'rewards' => [['type' => 'experience', 'details' => str_repeat('Dinner for two with wine. ', 3)]],
            'platforms' => ['instagram'],
            'niche_ids' => [$this->niche->id],
            'guests_allowed' => 1,
            'location_mode' => 'all',
            'slots' => [
                ['starts_at' => now()->addDays(4)->setTime(19, 30)->toDateTimeString(), 'capacity' => 2, 'party_size_max' => 2, 'instant_book' => true],
                ['starts_at' => now()->addDays(6)->setTime(20, 0)->toDateTimeString(), 'capacity' => 1],
            ],
        ], $override);
    }

    private function publish(array $override = []): int
    {
        return $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload($override))->assertCreated()->json('id');
    }

    public function test_a_new_invitation_keeps_what_was_chosen_under_more_options(): void
    {
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['deliver_days' => 30, 'repeat_allowed' => true]))
            ->assertCreated()->assertJsonPath('deliver_days', 30)->assertJsonPath('repeat_allowed', true);
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload())
            ->assertCreated()->assertJsonPath('deliver_days', 7)->assertJsonPath('repeat_allowed', false);
    }

    public function test_an_invitation_has_at_most_four_niches(): void
    {
        $ids = collect(range(1, 5))->map(fn ($i) => ContentNiche::query()->create(['name' => "Extra $i", 'slug' => "extra-$i", 'sort_order' => 50 + $i])->id);
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['niche_ids' => $ids->all()]))->assertStatus(422);
        $this->asBrand()->getJson('/api/v1/house/options')->assertJsonPath('limits.max_niches', 4);
        $this->publish(['niche_ids' => $ids->take(4)->all()]);
    }

    public function test_the_house_is_for_brands_only(): void
    {
        $this->asCreator()->getJson('/api/v1/house/desk')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->asCreator()->postJson('/api/v1/house/invitations', $this->payload())->assertForbidden();
    }

    public function test_guests_are_refused(): void
    {
        $this->getJson('/api/v1/house/desk')->assertUnauthorized();
    }

    public function test_publishing_creates_the_collection_offer_and_slots_and_creators_see_it(): void
    {
        $id = $this->publish();

        $this->asBrand()->getJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code)
            ->assertOk()
            ->assertJsonPath('title', 'Chef tasting menu')
            ->assertJsonPath('is_live', true)
            ->assertJsonCount(2, 'slots')
            ->assertJsonPath('window_start', now()->addDays(4)->toDateString())
            ->assertJsonPath('window_end', now()->addDays(6)->toDateString());

        $offer = Offer::query()->findOrFail($id);
        $this->assertSame(3, (int) $offer->slots);
        $this->assertSame('active', $offer->status);
        $this->assertSame($this->brand->id, $offer->brand_profile_id);

        $seen = collect($this->asCreator()->getJson('/api/v1/invitations')->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($seen);
        $this->assertSame(2, $seen['slots'][0]['remaining']);
        $this->assertTrue($seen['slots'][0]['instant_book']);
    }

    public function test_the_builder_enforces_the_club_limits(): void
    {
        // Cash is not a reward; each reward needs its words; each type once.
        foreach (['cash', 'both', 'comped'] as $type) {
            $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['rewards' => [['type' => $type, 'details' => str_repeat('Two hundred euros. ', 3)]]]))
                ->assertStatus(422)->assertJsonValidationErrors('rewards.0.type');
        }
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['rewards' => []]))
            ->assertStatus(422)->assertJsonValidationErrors('rewards');
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['rewards' => [['type' => 'custom', 'details' => '']]]))
            ->assertStatus(422)->assertJsonValidationErrors('rewards.0.details');
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['rewards' => [['type' => 'product', 'details' => str_repeat('A bottle. ', 4)], ['type' => 'product', 'details' => str_repeat('Another. ', 4)]]]))
            ->assertStatus(422)->assertJsonValidationErrors('rewards.1.type');
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['slots' => []]))
            ->assertStatus(422)->assertJsonValidationErrors('slots');
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['slots' => [['starts_at' => now()->subDay()->toDateTimeString(), 'capacity' => 1]]]))
            ->assertStatus(422)->assertJsonValidationErrors('slots.0.starts_at');
    }

    public function test_a_brand_publishes_and_invites_after_its_setup_and_our_approval(): void
    {
        $id = $this->publish();
        $code = Offer::query()->find($id)->code;
        $user = $this->brand->user;

        foreach ([['setup_open', ['photo'], now()], ['brand_not_approved', Setup::BRAND, null]] as [$why, $done, $approved]) {
            $user->forceFill(['setup_done' => $done])->save();
            $this->brand->forceFill(['approved_at' => $approved])->save();
            $this->brand = $this->brand->fresh();
            $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload())->assertForbidden()->assertJsonPath('error.context.why', $why);
            $this->asBrand()->postJson("/api/v1/house/invitations/{$code}/invite", ['username' => $this->creator->user->username])->assertForbidden()->assertJsonPath('error.context.why', $why);
        }
    }

    public function test_specific_locations_must_belong_to_the_brand(): void
    {
        $other = $this->makeBrand();
        $foreign = $other->locations()->first()->id;

        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['location_mode' => 'specific', 'location_ids' => [$foreign]]))
            ->assertStatus(422)->assertJsonPath('error.code', 'not_bookable');
    }

    public function test_pausing_hides_it_from_creators_and_resuming_brings_it_back(): void
    {
        $id = $this->publish();

        $this->asBrand()->patchJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code, ['status' => 'inactive'])->assertOk()->assertJsonPath('is_live', false);
        $this->assertNotContains($id, collect($this->asCreator()->getJson('/api/v1/invitations')->json('data'))->pluck('id'));

        $this->asBrand()->patchJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code, ['status' => 'active', 'title' => 'Renamed menu'])->assertOk()->assertJsonPath('title', 'Renamed menu');
        $this->assertContains($id, collect($this->asCreator()->getJson('/api/v1/invitations')->json('data'))->pluck('id'));
    }

    public function test_other_brands_cannot_see_or_change_an_invitation(): void
    {
        $id = $this->publish();
        $other = $this->makeBrand();
        $slot = OfferSlot::query()->where('offer_id', $id)->first();

        $this->asBrand($other)->getJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code)->assertNotFound();
        $this->asBrand($other)->patchJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code, ['status' => 'inactive'])->assertNotFound();
        $this->asBrand($other)->deleteJson("/api/v1/house/slots/{$slot->id}")->assertNotFound();
        $this->asBrand($other)->getJson('/api/v1/house/invitations')->assertJsonCount(0, 'data');
    }

    public function test_slots_can_be_added_but_not_moved_or_removed_once_booked(): void
    {
        $id = $this->publish();
        $slots = OfferSlot::query()->where('offer_id', $id)->orderBy('starts_at')->get();

        $this->asBrand()->postJson('/api/v1/house/invitations/'.Offer::query()->find($id)->code.'/slots', ['starts_at' => now()->addDays(9)->setTime(18, 0)->toDateTimeString(), 'capacity' => 4])
            ->assertCreated()->assertJsonCount(3, 'slots');
        $this->assertSame(7, (int) Offer::query()->find($id)->slots);

        // A booked slot is protected.
        app(CollaborationMachine::class)->request($this->creator, Offer::query()->find($id), $slots[0]);
        $this->asBrand()->putJson("/api/v1/house/slots/{$slots[0]->id}", ['starts_at' => now()->addDays(5)->toDateTimeString(), 'capacity' => 2])
            ->assertStatus(409)->assertJsonPath('error.code', 'slot_in_use');
        $this->asBrand()->deleteJson("/api/v1/house/slots/{$slots[0]->id}")->assertStatus(409);

        // An empty one is free to change and remove.
        $this->asBrand()->deleteJson("/api/v1/house/slots/{$slots[1]->id}")->assertOk()->assertJsonCount(2, 'slots');
    }

    public function test_the_last_date_stays_so_the_invitation_never_drops_out_of_every_list(): void
    {
        $id = $this->publish();
        $slots = OfferSlot::query()->where('offer_id', $id)->get();
        foreach ($slots->slice(1) as $slot) {
            $this->asBrand()->deleteJson("/api/v1/house/slots/{$slot->id}")->assertOk();
        }
        $this->asBrand()->deleteJson("/api/v1/house/slots/{$slots[0]->id}")->assertStatus(409)->assertJsonPath('error.code', 'last_date');
        $this->assertNotNull(Offer::query()->find($id)->visit_window_end);
    }

    public function test_more_places_move_the_waitlist_up_and_guests_set_every_dates_party(): void
    {
        $offer = Offer::query()->find($this->publish());
        $slot = OfferSlot::query()->where('offer_id', $offer->id)->orderBy('starts_at')->first();
        $slot->forceFill(['capacity' => 1, 'instant_book' => false])->save();
        $offer->forceFill(['allow_ineligible_to_apply' => true])->save();
        $machine = app(CollaborationMachine::class);
        $machine->accept($machine->request($this->creator, $offer, $slot), $this->brand->user);
        $waiting = $machine->request($this->makeInfluencer(), $offer, $slot);
        $this->assertSame('waitlisted', $waiting->status->value);

        $this->asBrand()->putJson("/api/v1/house/slots/{$slot->id}", ['starts_at' => $slot->starts_at->toIso8601String(), 'capacity' => 3])->assertOk();
        $this->assertSame('requested', $waiting->refresh()->status->value);

        $this->asBrand()->patchJson('/api/v1/house/invitations/'.$offer->code, ['guests_allowed' => 3])->assertOk()->assertJsonPath('slots.0.party_size_max', 4)->assertJsonPath('slots.1.party_size_max', 4);
    }

    public function test_the_desk_counts_what_needs_attention(): void
    {
        $id = $this->publish();
        $offer = Offer::query()->find($id);
        $machine = app(CollaborationMachine::class);
        $todaySlot = OfferSlot::query()->create(['offer_id' => $id, 'starts_at' => now()->setTime(23, 59, 0), 'capacity' => 5, 'party_size_max' => 1]);

        $machine->accept($machine->request($this->creator, $offer, $todaySlot), $this->brand->user);
        $second = $this->makeInfluencer();
        $second->niches()->create(['content_niche_id' => $this->niche->id]);
        $machine->request($second, $offer, OfferSlot::query()->where('offer_id', $id)->orderBy('starts_at')->first());

        $this->asBrand()->getJson('/api/v1/house/desk')
            ->assertOk()
            ->assertJsonPath('counts.requests', 1)
            ->assertJsonPath('counts.today', 1)
            ->assertJsonPath('counts.live_invitations', 1)
            ->assertJsonCount(1, 'requests')
            ->assertJsonCount(1, 'arrivals')
            ->assertJsonPath('requests.0.creator.followers', 50000);

        $this->asBrand()->getJson('/api/v1/house/desk')->assertJsonPath('counts.waiting', 1)->assertJsonPath('counts.sent', 0)->assertJsonCount(1, 'open')->assertJsonPath('open.0.kind', 'request')->assertJsonPath('open.0.word', 'Request');

        // An invitation it sent itself is not for it to answer.
        $third = $this->makeInfluencer();
        $machine->invite($this->brand->user, $third, $offer, OfferSlot::query()->where('offer_id', $id)->orderBy('starts_at')->first(), null);
        $this->asBrand()->getJson('/api/v1/house/desk')->assertJsonPath('counts.requests', 1)->assertJsonCount(1, 'requests')
            // But it is open, so it stands on the card, behind what waits for the brand (user decision 2026-12-31).
            ->assertJsonPath('counts.waiting', 1)->assertJsonPath('counts.sent', 1)->assertJsonPath('open.*.kind', ['request', 'sent'])->assertJsonPath('open.1.word', 'Invited');

        // Delivered content waits as well; a request that is answered leaves the card.
        Collaboration::query()->where('influencer_profile_id', $second->id)->update(['status' => Status::Declined->value]);
        Collaboration::query()->where('influencer_profile_id', $this->creator->id)->update(['status' => Status::Delivered->value]);
        $this->asBrand()->getJson('/api/v1/house/desk')->assertJsonPath('counts.waiting', 1)->assertJsonPath('open.*.kind', ['content', 'sent']);
    }

    public function test_the_locations_of_a_published_invitation_can_change_but_not_where_a_creator_is_booked(): void
    {
        $offer = Offer::query()->find($this->publish());
        $url = '/api/v1/house/invitations/'.$offer->code;
        [$a, $b, $c] = collect(['Brivibas iela 12', 'Tallinas iela 5', 'Jurmalas gatve 3'])->map(fn ($street) => $this->brand->locations()->create(['formatted_address' => "$street, Riga", 'city' => 'Riga', 'latitude' => 56.9, 'longitude' => 24.1])->id)->all();

        $this->asBrand()->patchJson($url, ['location_mode' => 'specific', 'location_ids' => [$a, $b]])->assertOk()
            ->assertJsonPath('location_mode', 'specific')->assertJsonCount(2, 'locations');

        $machine = app(CollaborationMachine::class);
        $slot = OfferSlot::query()->where('offer_id', $offer->id)->orderBy('starts_at')->first();
        $booking = $machine->request($this->creator, $offer->fresh(), $slot, null, 1, $a);
        $booking->forceFill(['status' => Status::Confirmed->value])->save();

        $this->asBrand()->patchJson($url, ['location_mode' => 'specific', 'location_ids' => [$b, $c]])->assertStatus(409)->assertJsonPath('error.code', 'location_in_use');
        $this->asBrand()->getJson($url)->assertJsonCount(2, 'locations');
        $this->asBrand()->patchJson($url, ['location_mode' => 'specific', 'location_ids' => [$a, $c]])->assertOk()->assertJsonPath('locations.1.id', $c);
        $this->asBrand()->patchJson($url, ['location_mode' => 'all'])->assertOk()->assertJsonPath('location_mode', 'all');

        // Another brand's location, or none at all.
        $other = $this->makeBrand()->locations()->create(['formatted_address' => 'Elsewhere 1', 'city' => 'Tallinn', 'latitude' => 59.4, 'longitude' => 24.7]);
        $this->asBrand()->patchJson($url, ['location_mode' => 'specific', 'location_ids' => [$other->id]])->assertStatus(422);
        $this->asBrand()->patchJson($url, ['location_mode' => 'specific', 'location_ids' => []])->assertStatus(422);
    }

    private function confirmedToday(): Collaboration
    {
        $id = $this->publish();
        $offer = Offer::query()->find($id);
        $machine = app(CollaborationMachine::class);
        $slot = OfferSlot::query()->create(['offer_id' => $id, 'starts_at' => now()->setTime(23, 59, 0), 'capacity' => 5, 'party_size_max' => 1]);

        return $machine->accept($machine->request($this->creator, $offer, $slot), $this->brand->user);
    }

    public function test_scanning_a_member_card_shows_who_it_is_and_todays_booking_then_checks_in(): void
    {
        $c = $this->confirmedToday();
        $member = $this->creator->user->code;

        // The scan only looks the card up: staff compare the photo before anything changes.
        $this->asBrand()->getJson("/api/v1/house/scan/{$member}")
            ->assertOk()
            ->assertJsonPath('member.code', $member)
            ->assertJsonPath('member.username', $this->creator->user->username)
            ->assertJsonPath('bookings.0.id', $c->id);
        $this->assertSame(Status::Confirmed, $c->fresh()->status);

        $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $member])
            ->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertSame('card', $c->fresh()->events->firstWhere('type', 'checked_in')->payload['method']);
    }

    public function test_staff_can_type_the_card_number_which_is_checked_first(): void
    {
        $c = $this->confirmedToday();
        $number = $this->creator->user->cardNumber();
        $spaced = substr($number, 0, 4).' '.substr($number, 4);
        $wrong = substr($number, 0, 7).(((int) $number[7] + 1) % 10);

        $this->asBrand()->getJson('/api/v1/house/scan/'.$wrong)->assertStatus(422)->assertJsonPath('error.code', 'pass_invalid_number');
        $this->asBrand()->getJson('/api/v1/house/scan/'.rawurlencode($spaced))
            ->assertOk()
            ->assertJsonPath('member.code', $this->creator->user->code)
            ->assertJsonPath('member.username', $this->creator->user->username)
            ->assertJsonPath('bookings.0.id', $c->id);

        $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $this->creator->user->code, 'typed' => true])
            ->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertSame('card_number', $c->fresh()->events->firstWhere('type', 'checked_in')->payload['method']);
    }

    public function test_the_card_must_be_this_bookings_creator(): void
    {
        $c = $this->confirmedToday();
        $someoneElse = $this->makeInfluencer()->user->code;

        $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $someoneElse])
            ->assertStatus(422)->assertJsonPath('error.code', 'pass_wrong_card');
        $this->asBrand()->getJson('/api/v1/house/scan/MZZZZ')->assertStatus(422)->assertJsonPath('error.code', 'pass_unknown_card');
        $this->assertSame(Status::Confirmed, $c->fresh()->status);
    }

    public function test_a_card_shows_no_bookings_another_day_or_with_another_brand(): void
    {
        $c = $this->confirmedToday();
        $member = $this->creator->user->code;

        $this->asBrand($this->makeBrand())->getJson("/api/v1/house/scan/{$member}")->assertOk()->assertJsonCount(0, 'bookings');
        $this->asBrand($this->makeBrand())->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $member])->assertStatus(422);
        $this->assertSame(Status::Confirmed, $c->fresh()->status);
    }

    public function test_guessing_scan_codes_is_rate_limited(): void
    {
        config(['collaboration.checkin_attempts_per_minute' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->asBrand()->getJson('/api/v1/house/scan/MZZZZ')->assertStatus(422);
        }

        $this->asBrand()->getJson('/api/v1/house/scan/MZZZZ')->assertStatus(429);
    }

    public function test_wrong_cards_for_a_booking_are_rate_limited(): void
    {
        config(['collaboration.checkin_attempts_per_minute' => 3]);
        $c = $this->confirmedToday();
        for ($i = 0; $i < 3; $i++) {
            $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => 'MZZZZ'])->assertStatus(422)->assertJsonPath('error.code', 'pass_wrong_card');
        }

        $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $this->creator->user->code])->assertStatus(429);
    }

    public function test_a_new_invitation_needs_its_own_cropped_cover(): void
    {
        Storage::fake('public');

        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['cover' => null]))->assertStatus(422);

        // The cropper's rectangle (source pixels) decides the 16:9 crop.
        $staged = $this->asBrand()->post('/api/v1/house/covers', [
            'image' => UploadedFile::fake()->image('wide.jpg', 3000, 2000),
            'crop_x' => 400, 'crop_y' => 200, 'crop_width' => 1600, 'crop_height' => 900,
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $file = 'campaigns/'.$staged['cover'].'.webp';
        Storage::disk('public')->assertExists($file);
        [$w, $h] = getimagesize(Storage::disk('public')->path($file));
        $this->assertSame([1200, 675], [$w, $h]);

        // Another brand cannot publish with it.
        $other = $this->makeBrand();
        $this->asBrand($other)->postJson('/api/v1/house/invitations', $this->payload(['cover' => $staged['cover']]))->assertStatus(422);

        $id = $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['cover' => $staged['cover']]))->assertCreated()->json('id');
        $offer = Offer::query()->find($id);
        $this->assertSame('storage/'.$file, $offer->feature_image);
        $this->assertSame('storage/'.$file, $offer->feature_image);

        $this->asCreator()->post('/api/v1/house/covers', ['image' => UploadedFile::fake()->image('x.jpg', 800, 450)], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_the_cover_photo_is_center_cropped_and_saved(): void
    {
        Storage::fake('public');
        $id = $this->publish();

        $url = $this->asBrand()->post('/api/v1/house/invitations/'.Offer::query()->find($id)->code.'/cover', ['image' => UploadedFile::fake()->image('cover.jpg', 1200, 675)], ['Accept' => 'application/json'])
            ->assertOk()->json('cover_url');

        $this->assertStringContainsString('storage/campaigns/', $url);
    }

    private function stage(string $key, ?BrandProfile $brand = null): string
    {
        Cache::put("house-cover:$key", ['brand' => ($brand ?? $this->brand)->id, 'path' => "storage/campaigns/$key.webp"], now()->addDay());

        return $key;
    }

    public function test_an_invitation_holds_a_gallery_of_one_to_five_photos(): void
    {
        foreach (['g1', 'g2', 'g3', 'g4', 'g5', 'g6'] as $k) {
            $this->stage($k);
        }
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['cover' => null, 'images' => []]))->assertStatus(422);
        $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['cover' => null, 'images' => ['g1', 'g2', 'g3', 'g4', 'g5', 'g6']]))->assertStatus(422);

        $id = $this->asBrand()->postJson('/api/v1/house/invitations', $this->payload(['cover' => null, 'images' => ['g1', 'g2', 'g3']]))
            ->assertCreated()->assertJsonPath('images.0.key', 'g1')->assertJsonCount(3, 'images')->json('id');
        $offer = Offer::query()->find($id);
        $this->assertSame('storage/campaigns/g1.webp', $offer->feature_image);
        $this->assertSame(['storage/campaigns/g2.webp', 'storage/campaigns/g3.webp'], $offer->gallery);

        // Creators see them in order, cover first.
        $images = $this->asCreator()->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->json('images');
        $this->assertCount(3, $images);
        $this->assertStringEndsWith('g1.webp', $images[0]);

        // Reorder, remove and add in one go: g3 becomes the cover, g1 goes.
        $this->asBrand()->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => ['g3', 'g2', 'g4']])
            ->assertOk()->assertJsonPath('images.0.key', 'g3')->assertJsonPath('images.2.key', 'g4');
        $offer->refresh();
        $this->assertSame('storage/campaigns/g3.webp', $offer->feature_image);
        $this->assertSame(['storage/campaigns/g2.webp', 'storage/campaigns/g4.webp'], $offer->gallery);

        // Never empty, never more than five, never a photo that is not theirs.
        $this->asBrand()->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => []])->assertStatus(422);
        $this->asBrand()->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => ['g3', 'g2', 'g4', 'g5', 'g6', 'g1']])->assertStatus(422);
        $this->asBrand()->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => ['g3', 'made-up']])->assertStatus(422);
        $other = $this->makeBrand();
        $this->stage('theirs', $other);
        $this->asBrand()->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => ['g3', 'theirs']])->assertStatus(422);
        $this->asBrand($other)->putJson("/api/v1/house/invitations/{$offer->code}/images", ['images' => ['theirs']])->assertNotFound();
        $this->assertSame('storage/campaigns/g3.webp', $offer->refresh()->feature_image);

        // Replacing the cover keeps the rest of the gallery.
        Storage::fake('public');
        $this->asBrand()->post("/api/v1/house/invitations/{$offer->code}/cover", ['image' => UploadedFile::fake()->image('c.jpg', 1200, 675)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(3, 'images');
    }

    public function test_options_list_niches_locations_and_limits(): void
    {
        $this->asBrand()->getJson('/api/v1/house/options')
            ->assertOk()
            ->assertJsonPath('niches.0.name', 'Food')
            ->assertJsonCount(1, 'locations')
            ->assertJsonStructure(['content' => [['kind', 'choices']], 'languages', 'limits' => ['description_min', 'description_max']]);
    }

    public function test_a_date_without_a_time_is_stored_as_any_time(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $day = now()->addDays(4)->toDateString();

        $this->actingAs($brand->user)
            ->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => $day.'T00:00', 'any_time' => true, 'capacity' => 2])
            ->assertCreated();

        $slot = $offer->bookingSlots()->where('any_time', true)->firstOrFail();
        $this->assertSame($day.' 23:59', $slot->starts_at->format('Y-m-d H:i'));

        // Today counts for an any-time date (its midnight has passed, the day has not).
        $this->actingAs($brand->user)
            ->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => now()->toDateString(), 'any_time' => true, 'capacity' => 1])
            ->assertCreated();
        $this->actingAs($brand->user)
            ->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => now()->subDay()->toDateString(), 'any_time' => true, 'capacity' => 1])
            ->assertUnprocessable();
    }

    public function test_a_timed_slot_keeps_the_moment_the_brand_meant(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $day = now()->addDays(4)->toDateString();

        // 19:30 in Riga (UTC+2) is 17:30 UTC.
        $this->actingAs($brand->user)
            ->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => $day.'T19:30:00+02:00', 'capacity' => 2])
            ->assertCreated();

        $slot = $offer->bookingSlots()->where('any_time', false)->latest('id')->firstOrFail();
        $this->assertSame($day.' 17:30', $slot->starts_at->utc()->format('Y-m-d H:i'));
    }

    public function test_several_rewards_are_published_in_order_and_shown_to_creators(): void
    {
        $terms = 'For a dedicated reel we propose a fee, to be agreed with you directly.';
        $id = $this->publish(['cash_amount' => 500, 'rewards' => [
            ['type' => 'custom', 'details' => $terms],
            ['type' => 'gift_card', 'details' => 'A 50 euro gift card for the bar, valid all season.'],
            ['type' => 'experience', 'details' => 'Dinner and drinks for two on the rooftop.'],
        ]]);
        $offer = Offer::query()->find($id);

        $this->assertSame(['experience', 'gift_card', 'custom'], array_column($offer->rewardList(), 'type'));
        $this->assertNull($offer->cash_amount);

        $this->asBrand()->getJson('/api/v1/house/invitations/'.$offer->code)->assertOk()
            ->assertJsonPath('rewards.0.type', 'experience')
            ->assertJsonPath('rewards.2.details', $terms)
            ->assertJsonMissingPath('payment');
    }

    public function test_a_brand_can_change_the_rewards(): void
    {
        $id = $this->publish();
        $code = Offer::query()->find($id)->code;

        $this->asBrand()->patchJson('/api/v1/house/invitations/'.$code, ['rewards' => [['type' => 'cash', 'details' => str_repeat('Money. ', 5)]]])
            ->assertStatus(422)->assertJsonValidationErrors('rewards.0.type');
        $this->asBrand()->patchJson('/api/v1/house/invitations/'.$code, ['rewards' => [['type' => 'product', 'details' => str_repeat('Our new fragrance. ', 3)]]])
            ->assertOk()->assertJsonPath('rewards.0.type', 'product')->assertJsonCount(1, 'rewards');
        // Other edits leave the rewards alone.
        $this->asBrand()->patchJson('/api/v1/house/invitations/'.$code, ['title' => 'Renamed again'])->assertOk()->assertJsonPath('rewards.0.type', 'product');
    }
}
