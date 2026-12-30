<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class CollaborationApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private Offer $offer;

    private InfluencerProfile $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->creator = $this->makeInfluencer();
    }

    private function slot(array $attributes = []): OfferSlot
    {
        return OfferSlot::query()->create(array_merge([
            'offer_id' => $this->offer->id,
            'starts_at' => now()->addDays(3),
            'capacity' => 1,
            'party_size_max' => 2,
        ], $attributes));
    }

    private function asCreator(?InfluencerProfile $creator = null): static
    {
        Sanctum::actingAs(($creator ?? $this->creator)->user);

        return $this;
    }

    private function asBrand(?BrandProfile $brand = null): static
    {
        Sanctum::actingAs(($brand ?? $this->brand)->user);

        return $this;
    }

    // ---- login -------------------------------------------------------

    public function test_login_returns_a_token_for_native_apps(): void
    {
        $user = $this->creator->user;

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);
    }

    public function test_login_rejects_bad_credentials(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => $this->creator->user->email, 'password' => 'nope'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_credentials');
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'bad']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'bad'])->assertStatus(429);
    }

    // ---- invitations -------------------------------------------------

    public function test_invitations_list_shows_slots_remaining_and_eligibility_reasons(): void
    {
        $this->offer->forceFill(['min_status' => 'city_elite'])->save();
        $this->slot(['capacity' => 3]);

        $this->asCreator()->getJson('/api/v1/invitations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->offer->id)
            ->assertJsonPath('data.0.slots.0.remaining', 3)
            ->assertJsonPath('data.0.eligibility.eligible', false)
            ->assertJsonPath('data.0.eligibility.reasons.status.ok', false)
            ->assertJsonPath('data.0.my_collaboration', null);
    }

    public function test_the_eligible_filter_hides_invitations_the_creator_does_not_qualify_for(): void
    {
        $this->offer->forceFill(['min_status' => 'city_elite'])->save();
        $this->slot();
        $this->asCreator()->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(1, 'data');
        $this->asCreator()->getJson('/api/v1/invitations?eligible=1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_ended_and_inactive_invitations_are_hidden(): void
    {
        $ended = $this->makeOffer($this->brand, ['visit_window_end' => now()->subDay()->toDateString()]);
        $paused = $this->makeOffer($this->brand, ['status' => 'inactive']);
        // Inside its window, but no date can be asked for: none at all, or its only one has started.
        $noDates = $this->makeOffer($this->brand);
        $started = $this->makeOffer($this->brand);
        $this->slot();
        $this->slot(['offer_id' => $ended->id]);
        $this->slot(['offer_id' => $paused->id]);
        $this->slot(['offer_id' => $started->id, 'starts_at' => now()->subMinute()]);
        $suspended = $this->makeBrand();
        $hidden = $this->makeOffer($suspended);
        $this->slot(['offer_id' => $hidden->id]);
        $suspended->user->forceFill(['suspended_at' => now()])->save();

        $ids = collect($this->asCreator()->getJson('/api/v1/invitations')->assertOk()->json('data'))->pluck('id');

        $this->assertContains($this->offer->id, $ids);
        $this->assertNotContains($ended->id, $ids);
        $this->assertNotContains($paused->id, $ids);
        $this->assertNotContains($noDates->id, $ids);
        $this->assertNotContains($started->id, $ids);
        $this->assertNotContains($hidden->id, $ids);
        $this->asCreator()->getJson('/api/v1/invitations/'.$hidden->code)->assertNotFound();
        $this->asCreator()->getJson('/api/v1/invitations/'.$ended->code)->assertNotFound();
    }

    public function test_brands_cannot_browse_invitations_as_creators(): void
    {
        $this->asBrand()->getJson('/api/v1/invitations')->assertForbidden();
    }

    // ---- the whole deal over HTTP -----------------------------------

    public function test_request_accept_check_in_deliver_approve(): void
    {
        $slot = $this->slot(['starts_at' => now()->setTime(23, 59, 0), 'capacity' => 2]);

        $id = $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id, 'note' => 'Hello'])
            ->assertCreated()
            ->assertJsonPath('status', 'requested')
            ->assertJsonPath('my_role', 'influencer')
            ->assertJsonPath('available_actions', ['cancel'])
            ->json('code');

        // The brand sees the same collaboration and may accept or decline.
        $this->asBrand()->getJson("/api/v1/collaborations/{$id}")
            ->assertOk()
            ->assertJsonPath('available_actions', ['accept', 'decline', 'start_conversation'])
            ->assertJsonPath('events.0.type', 'requested');

        $this->asBrand()->postJson("/api/v1/collaborations/{$id}/accept")->assertOk()->assertJsonPath('status', 'confirmed');

        $booking = Collaboration::query()->where('code', $id)->sole();
        $this->asBrand()->postJson('/api/v1/house/scan', ['collaboration_id' => $booking->id, 'card' => $this->creator->user->code])
            ->assertOk()->assertJsonPath('status', 'checked_in');

        $this->asCreator()->postJson("/api/v1/collaborations/{$id}/delivery", [])->assertStatus(422)->assertJsonPath('error.code', 'missing_proof');
        $this->asCreator()->postJson("/api/v1/collaborations/{$id}/delivery", ['url' => 'https://instagram.com/reel/x'])
            ->assertOk()->assertJsonPath('status', 'delivered')->assertJsonPath('delivery.url', 'https://instagram.com/reel/x');

        $this->asBrand()->postJson("/api/v1/collaborations/{$id}/approve")->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_domain_rule_violations_are_stable_json_errors(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $id = $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->json('code');

        $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])
            ->assertStatus(409)->assertJsonPath('error.code', 'already_requested');

        $this->asCreator()->postJson("/api/v1/collaborations/{$id}/accept")
            ->assertForbidden()->assertJsonPath('error.code', 'forbidden');

        $this->asCreator()->postJson("/api/v1/collaborations/{$id}/approve")
            ->assertForbidden();
        $this->asBrand()->postJson("/api/v1/collaborations/{$id}/accept")->assertOk();
        $this->asBrand()->postJson("/api/v1/collaborations/{$id}/accept")
            ->assertStatus(409)->assertJsonPath('error.code', 'invalid_transition');
    }

    public function test_strangers_get_a_404_not_a_403_so_ids_do_not_leak(): void
    {
        $slot = $this->slot();
        $id = $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->json('code');

        $otherCreator = $this->makeInfluencer();
        $otherBrand = $this->makeBrand();

        $this->asCreator($otherCreator)->getJson("/api/v1/collaborations/{$id}")->assertNotFound();
        $this->asCreator($otherCreator)->postJson("/api/v1/collaborations/{$id}/cancel")->assertNotFound();
        $this->asBrand($otherBrand)->getJson("/api/v1/collaborations/{$id}")->assertNotFound();
        $this->asBrand($otherBrand)->postJson("/api/v1/collaborations/{$id}/accept")->assertNotFound();
        $this->asBrand($otherBrand)->getJson('/api/v1/collaborations')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_creators_who_have_not_set_up_their_account_cannot_request(): void
    {
        $slot = $this->slot();
        foreach ([0, 1] as $status) {
            $this->creator->user->forceFill(['account_status' => $status])->save();
            $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])
                ->assertForbidden()->assertJsonPath('error.code', 'membership_pending');
        }

        $this->creator->user->forceFill(['account_status' => 2, 'setup_done' => ['photo', 'name']])->save();
        $this->creator = InfluencerProfile::query()->findOrFail($this->creator->id);
        $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])
            ->assertForbidden()->assertJsonPath('error.context.why', 'setup_open')->assertJsonPath('error.message', 'Finish setting up your account first.');
    }

    public function test_the_list_scopes_filter_by_stage(): void
    {
        $slot = $this->slot(['capacity' => 3]);
        $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->assertCreated();

        $this->asCreator()->getJson('/api/v1/collaborations?scope=requests')->assertJsonCount(1, 'data');
        $this->asCreator()->getJson('/api/v1/collaborations?scope=upcoming')->assertJsonCount(0, 'data');
        $this->asCreator()->getJson('/api/v1/collaborations?scope=past')->assertJsonCount(0, 'data');
    }

    public function test_a_brand_sees_what_it_sent_apart_from_what_it_received(): void
    {
        $machine = app(CollaborationMachine::class);
        $slot = $this->slot(['capacity' => 3]);
        $received = $machine->request($this->creator, $this->offer, $slot);
        $guest = $this->makeInfluencer();
        $sent = $machine->invite($this->brand->user, $guest, $this->offer, $slot, 'We would love to host you.');

        $this->asBrand()->getJson('/api/v1/collaborations?scope=requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $received->code);
        $this->asBrand()->getJson('/api/v1/collaborations?scope=sent')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $sent->code);
        $this->asBrand()->getJson('/api/v1/collaborations/counts')->assertJsonPath('requests', 1)->assertJsonPath('sent', 1);

        // A creator has one list for both ways.
        Sanctum::actingAs($guest->user);
        $this->getJson('/api/v1/collaborations?scope=requests')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/collaborations?scope=sent')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/collaborations/counts')->assertJsonPath('sent', 0);
    }

    public function test_a_brands_past_begins_with_the_content_waiting_for_it(): void
    {
        $slot = $this->slot(['capacity' => 5]);
        $codes = [];
        foreach (['delivered', 'checked_in', 'completed'] as $status) {
            $c = app(CollaborationMachine::class)->request($this->makeInfluencer(), $this->offer, $slot);
            $c->forceFill(['status' => $status])->save();
            $codes[] = $c->code;
        }

        $this->assertSame($codes, $this->asBrand()->getJson('/api/v1/collaborations?scope=past')->json('data.*.code'));
        $this->asBrand()->getJson('/api/v1/collaborations/counts')->assertJsonPath('to_approve', 1);
    }

    public function test_the_past_comes_together_by_how_it_ended(): void
    {
        $slot = $this->slot(['capacity' => 9]);
        foreach (['expired', 'completed', 'declined', 'no_show', 'cancelled', 'completed', 'not_delivered', 'disputed'] as $status) {
            app(CollaborationMachine::class)->request($this->makeInfluencer(), $this->offer, $slot)->forceFill(['status' => $status])->save();
        }

        $past = $this->asBrand()->getJson('/api/v1/collaborations?scope=past')->json('data');
        $this->assertSame(['disputed', 'completed', 'completed', 'no_show', 'not_delivered', 'cancelled', 'declined', 'expired'], array_column($past, 'status'));
        $this->assertGreaterThan($past[2]['id'], $past[1]['id'], 'The newest first within a kind.');

        // The pills on the page of what is over.
        $this->asBrand()->getJson('/api/v1/collaborations?scope=past&status=completed')->assertJsonCount(2, 'data')->assertJsonPath('data.0.status', 'completed');
        $this->asBrand()->getJson('/api/v1/collaborations?scope=past&status=confirmed')->assertJsonCount(0, 'data');
    }

    public function test_upcoming_lists_the_soonest_visit_first(): void
    {
        // Booked first but sooner: Home's "Next booking" is the first of this list.
        $later = $this->makeOffer($this->brand);
        $codes = [];
        foreach ([[$this->offer, 2], [$later, 9]] as [$offer, $days]) {
            $slot = $this->slot(['offer_id' => $offer->id, 'starts_at' => now()->addDays($days)]);
            $codes[] = $this->asCreator()->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->json('code');
            $this->asBrand()->postJson('/api/v1/collaborations/'.end($codes).'/accept')->assertOk();
        }

        foreach (['asCreator', 'asBrand'] as $side) {
            $this->{$side}()->getJson('/api/v1/collaborations?scope=upcoming')
                ->assertJsonPath('data.0.code', $codes[0])
                ->assertJsonPath('data.1.code', $codes[1]);
        }
    }

    public function test_counts_per_list_tab_follow_the_list_scopes(): void
    {
        $slot = $this->slot(['starts_at' => now()->setTime(23, 59, 0), 'capacity' => 2]);
        $code = $this->asCreator()->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->json('code');

        $this->asBrand()->getJson('/api/v1/collaborations/counts')
            ->assertOk()->assertExactJson(['requests' => 1, 'sent' => 0, 'today' => 0, 'upcoming' => 0, 'delivery' => 0, 'to_approve' => 0]);

        $this->asBrand()->postJson("/api/v1/collaborations/{$code}/accept")->assertOk();

        // Booked for today: it is in Today and in Upcoming, as the lists are.
        $this->asCreator()->getJson('/api/v1/collaborations/counts')
            ->assertOk()->assertExactJson(['requests' => 0, 'sent' => 0, 'today' => 1, 'upcoming' => 1, 'delivery' => 0, 'to_approve' => 0]);
        $this->assertCount(1, $this->asCreator()->getJson('/api/v1/collaborations?scope=today')->json('data'));
    }
}
