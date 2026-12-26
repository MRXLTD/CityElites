<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** What a status brings (user decision 2026-12-25): earlier invitations, invitations and extras kept for it, being first. */
class PerksTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private Offer $offer;

    private OfferSlot $slot;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 12:00:00');
        $this->brand = $this->makeBrand();
        [$this->offer, $this->slot] = $this->invitation();
        $this->machine = app(CollaborationMachine::class);
    }

    /** @return array{0: Offer, 1: OfferSlot} */
    private function invitation(array $attributes = [], array $slot = []): array
    {
        $niche = ContentNiche::query()->firstOrCreate(['slug' => 'food'], ['name' => 'Food', 'sort_order' => 1]);
        $offer = $this->makeOffer($this->brand, $attributes);
        $offer->platforms()->create(['platform' => 'instagram']);
        $offer->campaign->niches()->create(['content_niche_id' => $niche->id]);
        $slot = OfferSlot::query()->create($slot + ['offer_id' => $offer->id, 'starts_at' => now()->addDays(9), 'capacity' => 5, 'party_size_max' => 2]);

        return [$offer->fresh(), $slot];
    }

    private function creator(string $status = 'member'): InfluencerProfile
    {
        $p = $this->makeInfluencer();
        $p->niches()->create(['content_niche_id' => ContentNiche::query()->firstOrCreate(['slug' => 'food'], ['name' => 'Food', 'sort_order' => 1])->id]);
        if ($status !== 'member') {
            $p->forceFill(['status_override' => $status])->save();
        }
        Reputation::forCreator($p);

        return $p->fresh();
    }

    private function hours(int $insider = 6, int $club = 12, int $elite = 24): void
    {
        config(['collaboration.early_access' => ['insider' => $insider, 'club' => $club, 'city_elite' => $elite]]);
    }

    /** @return list<string> the invitations this creator finds in Discover */
    private function found(InfluencerProfile $creator): array
    {
        Sanctum::actingAs($creator->user);

        return $this->getJson('/api/v1/invitations')->assertOk()->json('data.*.code');
    }

    public function test_higher_statuses_see_a_new_invitation_first(): void
    {
        $this->hours();
        [$elite, $club, $insider, $member] = array_map($this->creator(...), ['city_elite', 'club', 'insider', 'member']);

        $this->assertSame([$this->offer->code], $this->found($elite), 'at once');
        $this->getJson("/api/v1/invitations/{$this->offer->code}")->assertJsonPath('early', true)->assertJsonPath('opens_at', null);
        foreach ([[0, $club], [11, $club], [17, $insider], [23, $member]] as [$hours, $creator]) {
            $this->travelTo($this->offer->created_at->copy()->addHours($hours));
            $this->assertSame([], $this->found($creator), "not after {$hours} hours");
        }
        foreach ([[12, $club], [18, $insider], [24, $member]] as [$hours, $creator]) {
            $this->travelTo($this->offer->created_at->copy()->addHours($hours));
            $this->assertSame([$this->offer->code], $this->found($creator), "after {$hours} hours");
        }
        $this->getJson("/api/v1/invitations/{$this->offer->code}")->assertJsonPath('early', false);
    }

    public function test_a_link_to_one_that_is_not_open_yet_says_when_it_is(): void
    {
        $this->hours();
        $member = $this->creator();
        Sanctum::actingAs($member->user);
        $opens = $this->offer->created_at->copy()->addDay();
        $this->getJson("/api/v1/invitations/{$this->offer->code}")->assertOk()->assertJsonPath('opens_at', $opens->toIso8601String());
        $this->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $this->slot->id])
            ->assertStatus(409)->assertJsonPath('error.code', 'not_open_yet')->assertJsonPath('error.context.opens_at', $opens->toIso8601String());

        // The brand invites whom it likes, whenever it likes.
        $c = $this->machine->invite($this->brand->user, $member, $this->offer, $this->slot);
        $this->assertSame(Status::Requested, $c->status);
        $this->getJson("/api/v1/invitations/{$this->offer->code}")->assertOk()->assertJsonPath('opens_at', null);
    }

    public function test_a_date_that_is_close_ends_the_head_start(): void
    {
        $this->hours();
        [$soon] = $this->invitation([], ['starts_at' => now()->addHours(47)]);
        $this->assertSame([$soon->code], $this->found($this->creator()));
        [$later] = $this->invitation([], ['starts_at' => now()->addHours(50)]);
        $this->assertSame('2027-01-11T14:00:00+00:00', EarlyAccess::opensAt($later->load('bookingSlots'), 'member')?->toIso8601String());
    }

    public function test_the_hours_are_the_admins_and_a_higher_status_never_waits_longer(): void
    {
        $this->hours(6, 2, 10);
        $this->assertSame([0, 6, 6, 10], array_map(EarlyAccess::hours(...), Reputation::STATUSES));
        $this->assertSame([['status' => 'insider', 'label' => 'Insider', 'hours' => 6], ['status' => 'club', 'label' => 'Club', 'hours' => 6], ['status' => 'city_elite', 'label' => 'City Elite', 'hours' => 10]], EarlyAccess::ladder());
        Sanctum::actingAs($this->creator()->user);
        $this->getJson('/api/v1/me/card')->assertOk()->assertJsonPath('early_access.2', ['status' => 'city_elite', 'label' => 'City Elite', 'hours' => 10]);
        $this->hours(0, 0, 0);
        $this->assertSame([], EarlyAccess::ladder());
    }

    public function test_guests_and_brands_see_on_a_profile_what_is_open_to_everyone(): void
    {
        $this->hours();
        $url = "/api/v1/profiles/{$this->brand->user->username}";
        $this->getJson($url)->assertOk()->assertJsonPath('open_invitations', 0)->assertJsonCount(0, 'items');
        Sanctum::actingAs($this->creator('city_elite')->user);
        $this->getJson($url)->assertOk()->assertJsonPath('open_invitations', 1);
        Sanctum::actingAs($this->brand->user);
        $this->getJson($url)->assertOk()->assertJsonPath('open_invitations', 1);
    }

    public function test_an_invitation_kept_for_a_status(): void
    {
        [$offer, $slot] = $this->invitation(['min_status' => 'club', 'allow_ineligible_to_apply' => true]);
        $insider = $this->creator('insider');
        Sanctum::actingAs($insider->user);
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()
            ->assertJsonPath('min_status', ['status' => 'club', 'label' => 'Club and up'])
            ->assertJsonPath('eligibility.eligible', false)->assertJsonPath('eligibility.may_request', false)->assertJsonPath('eligibility.reasons.status.ok', false);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertStatus(422)->assertJsonPath('error.code', 'not_eligible');
        $this->assertNotContains($offer->code, $this->getJson('/api/v1/invitations?eligible=1')->json('data.*.code'));

        Sanctum::actingAs($this->creator('city_elite')->user);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated();
    }

    public function test_something_on_top_from_a_status_up(): void
    {
        [$offer, $slot] = $this->invitation(['guests_allowed' => 1, 'extra_status' => 'club', 'extra_guests' => 1, 'extra_details' => 'A bottle of wine.']);
        $member = $this->creator();
        $club = $this->creator('club');

        Sanctum::actingAs($member->user);
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->assertJsonPath('guests_allowed', 1)->assertJsonPath('slots.0.party_size_max', 2)
            ->assertJsonPath('extra', ['status' => 'club', 'label' => 'Club and up', 'guests' => 1, 'details' => 'A bottle of wine.', 'yours' => false]);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id, 'party_size' => 3])->assertStatus(422);
        $plain = $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id, 'party_size' => 2])->assertCreated()->assertJsonPath('offer.extra', null)->json('code');

        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->assertJsonPath('guests_allowed', 2)->assertJsonPath('slots.0.party_size_max', 3)->assertJsonPath('extra.yours', true);
        $code = $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id, 'party_size' => 3])->assertCreated()
            ->assertJsonPath('party_size', 3)->assertJsonPath('offer.extra.details', 'A bottle of wine.')->json('code');

        // Agreed is agreed: the brand takes the extra away, and whoever is booked with it is asked.
        foreach ([$plain, $code] as $c) {
            $this->machine->accept(Collaboration::query()->where('code', $c)->sole(), $this->brand->user);
        }
        Sanctum::actingAs($this->brand->user);
        $this->patchJson("/api/v1/house/invitations/{$offer->code}", ['extra' => null])->assertOk()->assertJsonPath('extra', null);
        $this->assertNull(Collaboration::query()->where('code', $plain)->value('terms_proposed'), 'they never had it');
        Sanctum::actingAs($club->user);
        $this->getJson("/api/v1/collaborations/{$code}")->assertOk()->assertJsonPath('terms_change.extra', null)->assertJsonPath('terms_change.guests_allowed', 1)
            ->assertJsonPath('offer.extra.label', 'Club and up')->assertJsonPath('party_size', 3);
    }

    public function test_a_status_that_drops_later_keeps_what_it_was_promised(): void
    {
        [$offer, $slot] = $this->invitation(['extra_status' => 'club', 'extra_guests' => 1]);
        $club = $this->creator('club');
        $c = $this->machine->request($club, $offer, $slot);
        $club->forceFill(['status_override' => null])->save();
        Reputation::forCreator($club);
        Sanctum::actingAs($this->brand->user);
        $this->patchJson("/api/v1/house/invitations/{$offer->code}", ['brief' => str_repeat('Two reels and a story. ', 3)])->assertOk();
        $this->assertSame(1, $c->fresh()->agreed()['extra']['guests']);
        $this->assertSame(2, $c->fresh()->agreed()['guests_allowed']);
    }

    public function test_booked_at_once_from_a_status_up(): void
    {
        [$offer, $slot] = $this->invitation([], ['instant_book' => true, 'instant_min_tier' => 'club']);
        Sanctum::actingAs($this->creator('insider')->user);
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->assertJsonPath('slots.0.instant_book', false);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->assertJsonPath('status', 'requested');
        Sanctum::actingAs($this->creator('club')->user);
        $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->assertJsonPath('slots.0.instant_book', true);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->assertJsonPath('status', 'confirmed');
    }

    public function test_the_highest_status_is_first_on_the_waitlist_and_in_the_requests(): void
    {
        [$offer, $slot] = $this->invitation([], ['capacity' => 1]);
        $booked = $this->machine->accept($this->machine->request($this->creator(), $offer, $slot), $this->brand->user);
        $waiting = [];
        foreach (['member', 'club', 'insider', 'club'] as $i => $status) {
            $waiting[$i] = $this->machine->request($this->creator($status), $offer, $slot->fresh());
            $this->assertSame(Status::Waitlisted, $waiting[$i]->status);
        }
        Sanctum::actingAs($this->brand->user);
        $this->assertSame([$waiting[3]->code, $waiting[1]->code, $waiting[2]->code, $waiting[0]->code], $this->getJson('/api/v1/collaborations?scope=requests')->assertOk()->json('data.*.code'));

        $this->machine->cancel($booked, $booked->influencer->user);
        $this->assertSame(['waitlisted', 'requested', 'waitlisted', 'waitlisted'], array_map(fn ($c) => $c->fresh()->status->value, $waiting), 'who has waited longest among the highest');
    }

    public function test_a_brand_chooses_them_when_it_publishes_and_later(): void
    {
        $niche = ContentNiche::query()->first();
        Cache::put('house-cover:test-cover', ['brand' => $this->brand->id, 'path' => 'storage/campaigns/test-cover.webp'], now()->addDay());
        Sanctum::actingAs($this->brand->user);
        $this->getJson('/api/v1/house/options')->assertOk()->assertJsonPath('statuses.0', ['status' => 'insider', 'label' => 'Insider and up'])->assertJsonPath('statuses.2.label', 'City Elite only')->assertJsonPath('plan.tonight', true);
        $payload = [
            'cover' => 'test-cover', 'title' => 'Chef tasting menu', 'description' => str_repeat('A seven course tasting menu. ', 3), 'brief' => str_repeat('One reel and three stories please. ', 2),
            'collaboration_type' => 'review', 'rewards' => [['type' => 'experience', 'details' => str_repeat('Dinner for two with wine. ', 3)]], 'min_followers' => 5000, 'platforms' => ['instagram'], 'niche_ids' => [$niche->id],
            'location_mode' => 'all', 'min_status' => 'insider', 'extra' => ['status' => 'club', 'guests' => 2, 'details' => ' '],
            'slots' => [['starts_at' => now()->addDays(4)->toIso8601String(), 'capacity' => 2, 'instant_book' => true, 'instant_status' => 'city_elite']],
        ];
        $made = $this->postJson('/api/v1/house/invitations', $payload)->assertCreated()
            ->assertJsonPath('min_status', 'insider')->assertJsonPath('min_status_label', 'Insider and up')
            ->assertJsonPath('extra', ['status' => 'club', 'label' => 'Club and up', 'guests' => 2, 'details' => null])
            ->assertJsonPath('slots.0.instant_status', 'city_elite')->json();
        $this->patchJson("/api/v1/house/invitations/{$made['code']}", ['min_status' => null, 'extra' => ['status' => 'insider', 'guests' => 0, 'details' => 'Dessert']])->assertOk()
            ->assertJsonPath('min_status', null)->assertJsonPath('extra.details', 'Dessert')->assertJsonPath('extra.guests', 0);
        $this->patchJson("/api/v1/house/invitations/{$made['code']}", ['min_status' => 'member'])->assertStatus(422);
        $this->putJson("/api/v1/house/slots/{$made['slots'][0]['id']}", ['starts_at' => now()->addDays(4)->toIso8601String(), 'capacity' => 2, 'instant_book' => false, 'instant_status' => 'club'])->assertOk()->assertJsonPath('slots.0.instant_status', null);
    }

    public function test_a_status_that_changes_with_time_is_worked_out_again_every_day(): void
    {
        $club = $this->creator('club');
        $this->assertSame(2, (int) $club->status_rank);
        InfluencerProfile::query()->whereKey($club->id)->toBase()->update(['status_override' => null]);
        $this->artisan('statuses:refresh')->assertSuccessful();
        $this->assertSame(0, (int) $club->fresh()->status_rank);
    }
}
