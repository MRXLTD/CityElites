<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class ApplicationFlowTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_self_apply_to_range_offer_creates_application_and_conversation(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $influencer = $this->makeInfluencer();

        $this->actingAs($influencer->user)->postJson(route('applications.store'), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->addDays(3)->toDateString(),
        ])->assertOk()->assertJsonStructure(['conversation_url']);

        $application = Application::firstOrFail();
        $this->assertNotNull($application->conversation);

        // One application per campaign.
        $this->actingAs($influencer->user)->postJson(route('applications.store'), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->addDays(4)->toDateString(),
        ])->assertStatus(422);
    }

    public function test_cannot_apply_to_an_ended_offer(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), [
            'visit_window_start' => now()->subDays(10)->toDateString(),
            'visit_window_end' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->makeInfluencer()->user)->postJson(route('applications.store'), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->subDays(2)->toDateString(),
        ])->assertStatus(422);
    }

    public function test_cannot_pick_a_past_day_inside_a_window_that_opened_earlier(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), [
            'visit_window_start' => now()->subDays(5)->toDateString(),
            'visit_window_end' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs($this->makeInfluencer()->user)->postJson(route('applications.store'), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->subDays(2)->toDateString(),
        ])->assertStatus(422);
    }

    public function test_brand_cannot_accept_an_expired_application(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), [
            'visit_window_start' => now()->subDays(10)->toDateString(),
            'visit_window_end' => now()->subDay()->toDateString(),
        ]);
        $application = $this->makeApplication($offer, $this->makeInfluencer());

        $this->assertTrue($application->isExpired());

        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])
            ->assertStatus(422);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_accepting_with_a_known_future_date_auto_schedules(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $date = now()->addDays(3)->toDateString();
        $application = $this->makeApplication($offer, $this->makeInfluencer(), ['proposed_visit_date' => $date]);

        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])
            ->assertOk();

        $visit = Visit::where('application_id', $application->id)->firstOrFail();
        $this->assertSame('scheduled', $visit->status);
        $this->assertSame($date, $visit->scheduled_date->toDateString());
    }

    public function test_a_stale_past_proposed_date_is_not_auto_scheduled(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), [
            'visit_window_start' => now()->subDays(5)->toDateString(),
        ]);
        $application = $this->makeApplication($offer, $this->makeInfluencer(), [
            'proposed_visit_date' => now()->subDays(2)->toDateString(),
        ]);

        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])
            ->assertOk();

        $this->assertSame('accepted', $application->fresh()->status);
        $this->assertFalse(Visit::where('application_id', $application->id)->exists());
    }

    public function test_capacity_is_enforced_at_accept_time(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), ['slots' => 1]);
        $first = $this->makeApplication($offer, $this->makeInfluencer());
        $second = $this->makeApplication($offer, $this->makeInfluencer());

        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $first), ['status' => 'accepted'])->assertOk();
        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $second), ['status' => 'accepted'])->assertStatus(422);
    }

    public function test_invite_rejects_a_past_date_and_an_inactive_campaign(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $influencer = $this->makeInfluencer();

        $this->actingAs($brand->user)->postJson(route('brand.influencers.invite', $influencer), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->subDay()->toDateString(),
        ])->assertStatus(422);

        $offer->campaign->update(['status' => 'inactive']);

        $this->actingAs($brand->user)->postJson(route('brand.influencers.invite', $influencer), [
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'proposed_visit_date' => now()->addDays(2)->toDateString(),
        ])->assertStatus(422);
    }

    public function test_one_opening_message_then_locked_until_a_decision(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $influencer = $this->makeInfluencer();
        $application = $this->makeApplication($offer, $influencer);
        $conversation = $application->conversation;

        $this->actingAs($influencer->user)->postJson(route('chats.messages.store', $conversation), ['body' => 'Hi!'])->assertOk();
        $this->actingAs($influencer->user)->postJson(route('chats.messages.store', $conversation), ['body' => 'Again'])->assertStatus(403);
        $this->actingAs($this->brandUser($offer))->postJson(route('chats.messages.store', $conversation), ['body' => 'Reply'])->assertStatus(403);

        $this->actingAs($this->brandUser($offer))
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'chat'])->assertOk();
        $this->actingAs($this->brandUser($offer))->postJson(route('chats.messages.store', $conversation), ['body' => 'Reply'])->assertOk();
    }

    public function test_other_parties_cannot_touch_an_application(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $application = $this->makeApplication($offer, $this->makeInfluencer());
        $stranger = $this->makeBrand()->user;

        $this->actingAs($stranger)->getJson(route('brand.applications.show', $application))->assertForbidden();
        $this->actingAs($stranger)->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($this->makeInfluencer()->user)->getJson(route('offers.show', $application))->assertForbidden();
        $this->actingAs($stranger)->getJson(route('chats.show', $application->conversation))->assertForbidden();
    }

    public function test_display_status_label_handles_no_show(): void
    {
        $this->assertSame('No-Show', Application::displayStatusLabel('no_show'));
        $this->assertSame('Scheduled', Application::displayStatusLabel('scheduled'));
    }

    public function test_brand_cannot_re_decide_an_already_decided_application(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $application = $this->makeApplication($offer, $this->makeInfluencer());
        $brandUser = $this->brandUser($offer);

        $this->actingAs($brandUser)
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])
            ->assertOk();
        $acceptedCards = $application->conversation()->first()->messages()->where('event_type', 'offer_accepted')->count();

        // A second accept used to log a duplicate card + notification.
        $this->actingAs($brandUser)
            ->patchJson(route('brand.applications.update-status', $application), ['status' => 'accepted'])
            ->assertStatus(422);
        $this->assertSame($acceptedCards, $application->conversation()->first()->messages()->where('event_type', 'offer_accepted')->count());

        $declined = $this->makeApplication($this->makeOffer($offer->campaign->brandProfile), $this->makeInfluencer(), ['status' => 'rejected']);
        $this->actingAs($brandUser)
            ->patchJson(route('brand.applications.update-status', $declined), ['status' => 'accepted'])
            ->assertStatus(422);
        $this->assertSame('rejected', $declined->fresh()->status);
    }

    public function test_expired_application_is_shown_and_filterable_as_expired_on_both_sides(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), [
            'visit_window_start' => now()->subDays(10)->toDateString(),
            'visit_window_end' => now()->subDay()->toDateString(),
        ]);
        $influencer = $this->makeInfluencer();
        $application = $this->makeApplication($offer, $influencer);

        $this->assertSame('expired', $application->displayStatus());

        $this->actingAs($this->brandUser($offer))
            ->getJson(route('brand.applications.show', $application))
            ->assertOk()
            ->assertJson(['display_status' => 'expired', 'is_expired' => true]);

        $this->actingAs($this->brandUser($offer))
            ->get(route('brand.applications.index', ['status' => 'expired']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-application-id="'.$application->id.'"', false);

        $this->actingAs($this->brandUser($offer))
            ->get(route('brand.applications.index', ['status' => 'pending']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('data-application-id="'.$application->id.'"', false);

        $this->actingAs($influencer->user)
            ->get(route('offers.index', ['status' => 'expired']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-application-id="'.$application->id.'"', false);
    }

    public function test_accept_respects_capacity(): void
    {
        $offer = $this->makeOffer($this->makeBrand(), ['slots' => 1]);
        $first = $this->makeApplication($offer, $this->makeInfluencer());
        $second = $this->makeApplication($offer, $this->makeInfluencer());
        $brandUser = $this->brandUser($offer);

        $this->actingAs($brandUser)->patchJson(route('brand.applications.update-status', $first), ['status' => 'accepted'])->assertOk();
        $this->actingAs($brandUser)->patchJson(route('brand.applications.update-status', $second), ['status' => 'accepted'])->assertStatus(422);
        $this->assertSame('pending', $second->fresh()->status);
    }
}
