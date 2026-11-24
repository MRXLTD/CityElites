<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->creator->user))->assertOk()->assertSee('Member Card &amp; Standing', false)->assertSee($this->creator->user->code);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Bookings')->assertSee('Requests waiting');
    }

    public function test_admin_sets_a_creators_card_finish(): void
    {
        $user = $this->creator->user;

        $this->actingAs($this->admin)->post(route('admin.users.card.update', $user), ['card_finish' => 'noir', 'card_shimmer' => 'holo'])->assertSessionHas('admin_success');
        $this->actingAs($this->admin)->post(route('admin.users.card.update', $user), ['card_finish' => 'gold', 'card_shimmer' => 'holo'])->assertSessionHasErrors('card_finish');
        $this->assertSame(['noir', 'holo'], [$user->fresh()->card_finish, $user->fresh()->card_shimmer]);
    }
}
