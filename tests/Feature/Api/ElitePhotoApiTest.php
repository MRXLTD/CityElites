<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Messaging\CollabMessage;
use App\Models\InfluencerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** A City Elite creator's photo wears the crown wherever it appears (user decision 2026-12-23): every answer with their photo says so. */
class ElitePhotoApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_every_answer_with_their_photo_says_so(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 5, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $elite = $this->makeInfluencer();
        $elite->forceFill(['status_override' => 'city_elite'])->save();
        $member = $this->makeInfluencer();
        $theirs = $machine->request($elite, $offer, $slot);
        $other = $machine->request($member, $offer, $slot);

        // The Inbox shows conversations someone has written in.
        foreach ([$theirs, $other] as $c) {
            CollabMessage::query()->create(['collaboration_id' => $c->id, 'sender_user_id' => $brand->user_id, 'body' => 'Hello']);
        }

        Sanctum::actingAs($brand->user);
        $inbox = collect($this->getJson('/api/v1/inbox')->assertOk()->json('data'))->pluck('other.elite', 'code');
        $this->assertSame([true, false], [$inbox[$theirs->code], $inbox[$other->code]]);
        $this->getJson("/api/v1/collaborations/{$theirs->code}/thread")->assertJsonPath('other.elite', true);
        $this->getJson("/api/v1/collaborations/{$other->code}/thread")->assertJsonPath('other.elite', false);
        $this->getJson("/api/v1/collaborations/{$theirs->code}")->assertJsonPath('creator.badge.tier', 'city_elite');
        $updates = collect($this->getJson('/api/v1/notifications')->assertOk()->json('data'))->pluck('subject.elite', 'subject.username');
        $this->assertSame([true, false], [$updates[$elite->user->username], $updates[$member->user->username]]);
        $this->getJson('/api/v1/me')->assertJsonPath('elite', false);

        // Their own photo too; a brand's never.
        Sanctum::actingAs($elite->user);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('elite', true);
        $this->getJson('/api/v1/inbox')->assertJsonPath('data.0.other.elite', false);
        $this->getJson("/api/v1/collaborations/{$theirs->code}/thread")->assertJsonPath('other.elite', false);
    }

    public function test_the_quick_check_for_lists_agrees_with_the_rules(): void
    {
        $earned = $this->makeInfluencer();
        $few = $this->makeInfluencer();
        $lowered = $this->makeInfluencer();
        $brands = collect(range(1, 10))->map(fn () => $this->makeBrand());
        $rate = function (InfluencerProfile $creator, int $perBrand) use ($brands): void {
            foreach ($brands as $brand) {
                foreach (range(1, $perBrand) as $_) {
                    Collaboration::forceCreate([
                        'offer_id' => $this->makeOffer($brand)->id, 'brand_profile_id' => $brand->id, 'influencer_profile_id' => $creator->id,
                        'status' => 'completed', 'initiated_by' => 'influencer', 'confirmed_at' => now()->subWeek(), 'completed_at' => now()->subDay(),
                        'brand_rates_creator' => true, 'brand_rated_at' => now()->subDay(), 'creator_rates_brand' => true, 'creator_rated_at' => now()->subDay(),
                    ]);
                }
            }
        };
        $rate($earned, 3); // 30 with ten brands
        $rate($few, 2);
        $rate($lowered, 3);
        $lowered->forceFill(['status_override' => 'club'])->save();

        $quick = Reputation::elite([$earned->id, $few->id, $lowered->id, null, $earned->id]);
        $this->assertSame([$earned->id => true, $few->id => false, $lowered->id => false], [$earned->id => $quick[$earned->id], $few->id => $quick[$few->id], $lowered->id => $quick[$lowered->id]]);
        foreach ([$earned, $few, $lowered] as $creator) {
            $this->assertSame(Reputation::forCreator($creator->refresh())['status'] === 'city_elite', $quick[$creator->id]);
        }
        $this->assertSame([], Reputation::elite([null]));
    }
}
