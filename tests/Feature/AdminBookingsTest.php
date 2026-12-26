<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Collaboration\Terms;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Domain\Collaboration\Reputation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Admin oversight of v2 invitations and bookings: dates, overrides, pages. */
class AdminBookingsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $admin;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['account_type' => 'admin']);
        $this->admin->forceFill(['account_status' => 2])->save();
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
        $this->offer = $this->makeOffer($this->brand);
        $this->machine = app(CollaborationMachine::class);
    }

    private function slot(array $attributes = []): OfferSlot
    {
        return OfferSlot::query()->create(array_merge(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2], $attributes));
    }

    private function confirmed(?OfferSlot $slot = null): Collaboration
    {
        return $this->machine->accept($this->machine->request($this->creator, $this->offer, $slot ?? $this->slot()), $this->brand->user);
    }

    private function form(array $extra = []): array
    {
        return array_merge([
            'collaboration_type' => 'review',
            'brand_brief' => str_repeat('Brief text here. ', 4),
            'payment_type' => 'experience',
            'reward_details' => ['experience' => str_repeat('Dinner for two. ', 4)],
            'min_followers' => max(5000, (int) config('app.min_followers_threshold')),
            'location_mode' => 'all',
            'platforms' => ['instagram'],
            'guests_allowed' => 1,
        ], $extra);
    }

    public function test_saving_a_v2_invitation_never_overwrites_the_window_its_dates_drive(): void
    {
        $this->slot(['starts_at' => now()->addDays(3)]);
        $this->slot(['starts_at' => now()->addDays(9)]);
        $this->offer->syncWindowFromSlots();
        $window = [$this->offer->visit_window_start->toDateString(), $this->offer->visit_window_end->toDateString()];

        // Even a form carrying old timing fields leaves the window and capacity alone.
        $this->actingAs($this->admin)->patch(route('admin.campaigns.offers.update', [$this->offer->campaign_id, $this->offer]), $this->form([
            'timing_mode' => 'specific', 'dates' => [now()->subDay()->toDateString()], 'slots' => 1,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->offer->refresh();
        $this->assertSame($window, [$this->offer->visit_window_start->toDateString(), $this->offer->visit_window_end->toDateString()]);
        $this->assertSame(4, (int) $this->offer->slots);
        $this->assertTrue($this->offer->isBookable());
    }

    public function test_admin_adds_a_date_in_their_zone_and_an_any_time_date_and_removes_a_free_one(): void
    {
        $this->slot();
        $url = route('admin.campaigns.offers.slots.store', [$this->offer->campaign_id, $this->offer]);
        $day = now()->addDays(5)->toDateString();

        $this->actingAs($this->admin)->post($url, ['day' => $day, 'time' => '19:30', 'tz' => 'Europe/Riga', 'capacity' => 3])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['day' => $day, 'capacity' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['day' => now()->subDay()->toDateString(), 'capacity' => 1])->assertSessionHasErrors('day');

        $timed = $this->offer->bookingSlots()->where('any_time', false)->where('capacity', 3)->firstOrFail();
        $this->assertSame($day.' 17:30', $timed->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertTrue($this->offer->bookingSlots()->where('any_time', true)->exists());
        $this->assertSame(6, (int) $this->offer->refresh()->slots);

        $this->actingAs($this->admin)->delete(route('admin.offer-slots.destroy', $timed))->assertSessionHas('admin_success');
        $this->assertModelMissing($timed);
    }

    public function test_a_date_with_bookings_cannot_be_removed(): void
    {
        $c = $this->confirmed();
        $this->slot();

        $this->actingAs($this->admin)->delete(route('admin.offer-slots.destroy', $c->slot))->assertSessionHas('admin_error');
        $this->assertModelExists($c->slot);
    }

    public function test_admin_moves_a_booking_and_both_parties_are_told(): void
    {
        $c = $this->confirmed();
        $other = $this->slot(['starts_at' => now()->addDays(6)]);

        $this->actingAs($this->admin)->post(route('admin.collaborations.move', $c), ['slot_id' => $other->id, 'reason' => 'Brand asked us'])
            ->assertSessionHas('admin_success');

        $c->refresh();
        $this->assertSame($other->id, $c->offer_slot_id);
        $this->assertSame('admin', $c->events->last()->payload['by']);
        $this->assertTrue(AppNotification::query()->where('user_id', $this->creator->user_id)->where('title', 'Your booking has a new date')->exists());
        $this->assertTrue(AppNotification::query()->where('user_id', $this->brand->user_id)->where('title', 'A booking has a new date')->exists());
    }

    public function test_admin_undoes_a_mistaken_no_show_and_completes_a_stuck_visit(): void
    {
        $c = $this->confirmed();
        Collaboration::query()->whereKey($c->id)->update(['status' => Status::NoShow->value]);

        $this->actingAs($this->admin)->post(route('admin.collaborations.attended', $c), ['reason' => 'They came, the scan failed'])->assertSessionHas('admin_success');
        $this->assertSame(Status::CheckedIn, $c->fresh()->status);
        $this->assertSame('admin', $c->fresh()->events->firstWhere('type', 'checked_in')->payload['method']);

        $this->actingAs($this->admin)->post(route('admin.collaborations.complete', $c), ['reason' => 'Content posted, brand away'])->assertSessionHas('admin_success');
        $this->assertSame(Status::Completed, $c->fresh()->status);

        // A refused transition reports instead of failing.
        $this->actingAs($this->admin)->post(route('admin.collaborations.complete', $c), ['reason' => 'Again'])->assertSessionHas('admin_error');
    }

    public function test_overrides_need_a_reason_and_an_admin(): void
    {
        $c = $this->confirmed();

        $this->actingAs($this->admin)->post(route('admin.collaborations.attended', $c), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->brand->user)->post(route('admin.collaborations.attended', $c), ['reason' => 'Trying'])->assertNotFound();
        $this->assertSame(Status::Confirmed, $c->fresh()->status);
    }

    public function test_admin_pages_render_with_v2_data(): void
    {
        $c = $this->confirmed($this->slot(['starts_at' => now()->addDays(2)->setTime(23, 59), 'any_time' => true]));
        $this->slot(['starts_at' => now()->addDays(8)]);

        $this->actingAs($this->admin)->get(route('admin.collaborations.show', $c))
            ->assertOk()->assertSee($c->code)->assertSee('Any time')->assertSee('Move booking')->assertSee('Mark attended');
        $this->actingAs($this->admin)->get(route('admin.collaborations.index', ['q' => $c->code]))->assertOk()->assertSee($c->code);
        $this->actingAs($this->admin)->get(route('admin.collaborations.index', ['type' => 'attendance']))->assertOk()->assertDontSee($c->code);
        $this->actingAs($this->admin)->get(route('admin.campaigns.offers.edit', [$this->offer->campaign_id, $this->offer]))
            ->assertOk()->assertSee('Add date')->assertDontSee('Timing Mode');
        $this->actingAs($this->admin)->get(route('admin.campaigns.edit', $this->offer->campaign_id))->assertOk()->assertSee('1 booking(s)', false);
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->creator->user))->assertOk()->assertSee('Member Card &amp; Status', false)->assertSee($this->creator->user->code);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Bookings')->assertSee('Requests waiting');
    }

    public function test_admin_sets_a_creators_card_finish(): void
    {
        $user = $this->creator->user;

        $this->actingAs($this->admin)->post(route('admin.users.card.update', $user), ['card_finish' => 'black', 'card_shimmer' => 'holo'])->assertSessionHas('admin_success');
        $this->actingAs($this->admin)->post(route('admin.users.card.update', $user), ['card_finish' => 'noir', 'card_shimmer' => 'holo'])->assertSessionHasErrors('card_finish');
        $this->assertSame(['black', 'holo'], [$user->fresh()->card_finish, $user->fresh()->card_shimmer]);
    }

    public function test_admin_fixes_a_creators_status_until_set_back_to_automatic(): void
    {
        $user = $this->creator->user;
        $user->forceFill(['card_finish' => 'gold', 'card_shimmer' => 'glitter'])->save();

        $this->actingAs($this->admin)->post(route('admin.users.status.update', $user), ['status' => 'city_elite'])->assertSessionHas('admin_success');
        $profile = $this->creator->refresh();
        $this->assertSame(['city_elite', $this->admin->id], [$profile->status_override, $profile->status_override_by]);
        $standing = Reputation::forCreator($profile);
        $this->assertSame(['city_elite', 'member', true], [$standing['status'], $standing['earned'], $standing['set_by_admin']]);

        // The card follows: status, label and the City Elite finish.
        $this->actingAs($user->fresh())->getJson('/api/v1/me/card')->assertJsonPath('tier', 'city_elite')->assertJsonPath('tier_label', 'Elite')->assertJsonPath('finish', 'gold');
        $this->actingAs($this->admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('Set by admin')->assertSee('Rules give');
        // Members see the status, never that an admin set it.
        $this->actingAs($this->makeInfluencer()->user)->getJson('/api/v1/profiles/'.$user->username)->assertJsonPath('standing.status', 'city_elite')->assertJsonMissingPath('standing.set_by_admin')->assertJsonMissingPath('standing.earned');

        $this->actingAs($this->admin)->post(route('admin.users.status.update', $user), ['status' => 'legend'])->assertSessionHasErrors('status');
        $support = User::factory()->create(['account_type' => 'admin']);
        $support->forceFill(['admin_role' => 'support'])->save();
        $this->actingAs($support)->post(route('admin.users.status.update', $user), ['status' => 'member']);
        $this->assertSame('city_elite', $this->creator->refresh()->status_override);

        $this->actingAs($this->admin)->post(route('admin.users.status.update', $user), ['status' => 'auto'])->assertSessionHas('admin_success');
        $this->assertNull($this->creator->refresh()->status_override);
        $this->actingAs($user->fresh())->getJson('/api/v1/me/card')->assertJsonPath('tier', 'member')->assertJsonPath('finish', 'standard');
        // Both changes are in the admin log.
        $this->assertSame(2, \App\Models\AdminAction::query()->where('action', 'users.status.update')->count());
    }

    public function test_admin_confirms_a_request_and_a_waitlisted_place_for_a_silent_party(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $c = $this->machine->request($this->creator, $this->offer, $slot);
        $second = $this->machine->request($this->makeInfluencer(), $this->offer, $slot);

        $this->actingAs($this->admin)->post(route('admin.collaborations.confirm', $c), ['reason' => 'Brand agreed by phone'])->assertSessionHas('admin_success');
        $this->assertSame(Status::Confirmed, $c->refresh()->status);
        foreach ([$this->brand->user_id, $this->creator->user_id] as $userId) {
            $this->assertSame(1, AppNotification::query()->where('user_id', $userId)->where('type', 'v2_confirmed')->count());
        }
        // Full now: the second one is refused with a message, not an error page.
        $this->actingAs($this->admin)->post(route('admin.collaborations.confirm', $second), ['reason' => 'No room'])->assertSessionHas('admin_error');
        $this->assertSame(Status::Requested, $second->refresh()->status);
    }

    public function test_admin_changes_and_clears_ratings_and_standing_follows(): void
    {
        $c = $this->confirmed();
        $this->actingAs($this->admin)->post(route('admin.collaborations.rate', $c), ['brand_stars' => '5', 'creator_stars' => '', 'reason' => 'Too early'])->assertSessionHas('admin_error');

        $this->machine->adminCheckIn($c, $this->admin, 'Came');
        $this->machine->deliver($c->refresh(), $this->creator->user, ['https://instagram.com/p/one']);
        $this->machine->rate($c->refresh(), $this->brand->user, 2, 'Came late');
        $this->actingAs($this->admin)->get(route('admin.collaborations.show', $c))->assertOk()->assertSee('Save ratings')->assertSee('Came late');

        $this->actingAs($this->admin)->post(route('admin.collaborations.rate', $c), ['brand_stars' => '4', 'creator_stars' => '5', 'reason' => 'Disputed, settled'])->assertSessionHas('admin_success');
        $c->refresh();
        $this->assertTrue($c->brand_rates_creator);
        $this->assertSame(4, (int) $c->brand_stars);
        $this->assertNotNull($c->creator_rated_at);
        $this->assertSame(100, \App\Domain\Collaboration\Reputation::forCreator($this->creator)['score']);
        $this->assertSame(1, $c->events()->where('type', 'rating_changed')->count());
        $this->assertSame(1, $c->events()->where('type', 'ratings_revealed')->count());

        // Cleared: that side may rate again.
        $this->actingAs($this->admin)->post(route('admin.collaborations.rate', $c), ['brand_stars' => '', 'creator_stars' => '5', 'reason' => 'Rated the wrong person'])->assertSessionHas('admin_success');
        $this->assertContains('rate', $c->refresh()->availableActionsFor($this->brand->user));
        $this->assertSame(0, \App\Domain\Collaboration\Reputation::forCreator($this->creator)['rated']);
    }

    public function test_undoing_a_no_show_is_refused_when_the_creator_has_a_new_booking(): void
    {
        $c = $this->confirmed($this->slot());
        $c->forceFill(['status' => Status::NoShow])->save();
        $this->machine->request($this->creator, $this->offer, $this->slot(['starts_at' => now()->addDays(8)]));
        $this->actingAs($this->admin)->post(route('admin.collaborations.attended', $c), ['reason' => 'They came'])->assertSessionHas('admin_error');
        $this->assertSame(Status::NoShow, $c->refresh()->status);
    }

    public function test_admin_changes_places_and_the_waitlist_moves_up_by_as_many(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $this->confirmed($slot);
        $first = $this->machine->request($this->makeInfluencer(), $this->offer, $slot);
        $second = $this->machine->request($this->makeInfluencer(), $this->offer, $slot);

        $this->actingAs($this->admin)->patch(route('admin.offer-slots.update', $slot), ['capacity' => 2, 'instant_book' => '1'])->assertSessionHas('admin_success');
        $this->assertSame(Status::Requested, $first->refresh()->status);
        $this->assertSame(Status::Waitlisted, $second->refresh()->status);
        $this->assertTrue($slot->refresh()->instant_book);
        $this->assertSame(2, (int) $this->offer->refresh()->slots);

        $this->machine->accept($first, $this->brand->user);
        $this->actingAs($this->admin)->patch(route('admin.offer-slots.update', $slot), ['capacity' => 1])->assertSessionHas('admin_error');
    }

    public function test_the_collaboration_type_is_fixed_while_bookings_are_open(): void
    {
        $c = $this->confirmed();
        $url = route('admin.campaigns.offers.update', [$this->offer->campaign_id, $this->offer]);
        $this->actingAs($this->admin)->patch($url, $this->form(['collaboration_type' => 'attendance']))->assertSessionHasErrors('collaboration_type');
        $this->machine->adminCancel($c, $this->admin, 'Done with it');
        $this->actingAs($this->admin)->patch($url, $this->form(['collaboration_type' => 'attendance']))->assertSessionHasNoErrors();
    }

    public function test_the_admin_form_follows_the_brand_apps_limits_and_dates_follow_the_guests(): void
    {
        $slot = $this->slot(['party_size_max' => 2]);
        $url = route('admin.campaigns.offers.update', [$this->offer->campaign_id, $this->offer]);
        $this->actingAs($this->admin)->patch($url, $this->form(['guests_allowed' => 6]))->assertSessionHasErrors('guests_allowed');
        $this->actingAs($this->admin)->patch($url, $this->form(['name' => 'Abc']))->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->patch($url, $this->form(['guests_allowed' => 4]))->assertSessionHasNoErrors();
        $this->assertSame(5, (int) $slot->refresh()->party_size_max);
    }

    public function test_admin_sets_what_a_status_brings_and_whoever_is_booked_is_asked(): void
    {
        $booked = $this->confirmed($slot = $this->slot(['instant_book' => true]));
        $url = route('admin.campaigns.offers.update', [$this->offer->campaign, $this->offer]);
        $terms = ['brand_brief' => $this->offer->brand_brief ?? str_repeat('Brief text here. ', 4)];
        $this->actingAs($this->admin)->patch($url, $this->form($terms + ['min_status' => 'insider', 'extra' => ['status' => 'club', 'guests' => 1, 'details' => 'A bottle of wine']]))->assertSessionHasNoErrors()->assertSessionHas('admin_success');
        $offer = $this->offer->fresh();
        $this->assertSame(['insider', ['status' => 'club', 'guests' => 1, 'details' => 'A bottle of wine']], [$offer->min_status, $offer->extra()]);
        $this->assertContains('brief', Terms::changed($booked->fresh()->agreed(), $booked->fresh()->terms_proposed));
        $this->patch($url, $this->form(['min_status' => 'member']))->assertSessionHasErrors('min_status');
        $this->patch($url, $this->form(['min_status' => '', 'extra' => ['status' => '', 'guests' => 2, 'details' => 'Nothing']]))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$this->offer->fresh()->min_status, $this->offer->fresh()->extra()]);

        $this->patch(route('admin.offer-slots.update', $slot), ['capacity' => 2, 'instant_book' => 1, 'instant_status' => 'club'])->assertSessionHas('admin_success');
        $this->assertSame('club', $slot->fresh()->instant_min_tier);
        $this->patch(route('admin.offer-slots.update', $slot), ['capacity' => 2, 'instant_status' => 'club'])->assertSessionHas('admin_success');
        $this->assertNull($slot->fresh()->instant_min_tier);
        $this->get(route('admin.campaigns.offers.edit', [$this->offer->campaign, $this->offer]))->assertOk()->assertSee('City Elite only')->assertSee('Something on top for a status');
    }

    public function test_admin_sees_what_was_handed_in_and_a_members_trips(): void
    {
        Storage::fake('local');
        $c = $this->confirmed();
        Storage::disk('local')->put('deliveries/1/a.webp', 'picture');
        $c->deliveryItems()->create(['kind' => 'link', 'url' => 'https://example.test/reel', 'sent_at' => now()]);
        $picture = $c->deliveryItems()->create(['kind' => 'picture', 'path' => 'deliveries/1/a.webp']);
        $city = DB::table('locations')->insertGetId(['name' => 'Porto', 'country' => 'Portugal', 'country_code' => 'PT']);
        $this->creator->trips()->create(['location_id' => $city, 'starts_on' => now()->addDays(3), 'ends_on' => now()->addDays(5)]);
        $url = route('admin.collaborations.picture', [$c, $picture->id]);
        $this->actingAs($this->admin)->get(route('admin.collaborations.show', $c))->assertOk()->assertSee('https://example.test/reel')->assertSee($url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('admin.users.edit', $this->creator->user))->assertOk()->assertSee('Porto')->assertSee('Last opened');
        $this->actingAs($this->brand->user)->get($url)->assertNotFound();
    }

    public function test_an_old_invitation_without_dates_comes_back_with_its_first_one(): void
    {
        $edit = route('admin.campaigns.offers.edit', [$this->offer->campaign_id, $this->offer]);
        $this->actingAs($this->admin)->get($edit)->assertOk()->assertSee('creators do not see this invitation')->assertDontSee('Timing Mode');
        $this->actingAs($this->admin)->post(route('admin.campaigns.offers.slots.store', [$this->offer->campaign_id, $this->offer]), ['day' => now()->addDays(4)->toDateString(), 'capacity' => 2])->assertSessionHas('admin_success');
        $ids = collect($this->actingAs($this->creator->user, 'sanctum')->getJson('/api/v1/invitations')->assertOk()->json('data'))->pluck('id');
        $this->assertContains($this->offer->id, $ids);
    }

    public function test_a_removed_message_takes_its_location_and_its_notification_text_with_it(): void
    {
        $c = $this->confirmed();
        $threads = app(\App\Domain\Messaging\ThreadService::class);
        $m = $threads->send($c, $this->creator->user, 'Something rude');
        $l = $threads->send($c, $this->creator->user, null, null, null, ['lat' => 38.7, 'lng' => -9.1]);

        $this->actingAs($this->admin)->delete(route('admin.collab-messages.remove', $l))->assertSessionHas('admin_success');
        $this->assertNull($l->refresh()->attachment_lat);
        $this->assertSame('This message was removed', AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'message')->latest('id')->value('body'));
        $this->actingAs($this->admin)->delete(route('admin.collab-messages.remove', $m))->assertSessionHas('admin_success');
        $this->assertNull($m->refresh()->body);
        $this->actingAs($this->admin)->get(route('admin.collaborations.show', $c))->assertOk()->assertDontSee('Something rude');
    }

    public function test_legacy_decisions_are_only_possible_where_the_legacy_app_is_served(): void
    {
        $application = $this->makeApplication($this->offer, $this->creator);
        $this->actingAs($this->admin)->post(route('admin.applications.status', $application), ['status' => 'accepted'])->assertRedirect();
        config(['app.legacy_ui' => false]);
        $other = $this->makeApplication($this->makeOffer($this->brand), $this->creator);
        $this->actingAs($this->admin)->post(route('admin.applications.status', $other), ['status' => 'accepted'])->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.applications.index'))->assertNotFound();
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertDontSee('Legacy');
    }
}
