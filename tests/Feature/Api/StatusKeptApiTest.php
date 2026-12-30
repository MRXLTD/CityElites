<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** A creator's status is never lost, and their own profile shows how far the next one is (user decisions 2026-12-30). */
class StatusKeptApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_status_once_reached_stays_and_a_bar_leads_to_the_next(): void
    {
        $creator = $this->makeInfluencer();
        $brands = [$this->makeBrand(), $this->makeBrand(), $this->makeBrand(), $this->makeBrand(), $this->makeBrand()];
        $rate = function (int $n, int $stars) use ($creator, $brands) {
            foreach (range(1, $n) as $i) {
                Collaboration::forceCreate([
                    'offer_id' => $this->makeOffer($brands[$i % 5])->id, 'brand_profile_id' => $brands[$i % 5]->id, 'influencer_profile_id' => $creator->id,
                    'status' => 'completed', 'initiated_by' => 'influencer', 'confirmed_at' => now()->subWeek(), 'completed_at' => now()->subDay(),
                    'brand_rates_creator' => $stars >= Reputation::POSITIVE_STARS, 'brand_stars' => $stars, 'brand_rated_at' => now()->subDay(), 'creator_rates_brand' => true, 'creator_rated_at' => now()->subDay(),
                ]);
            }
        };
        $bar = fn () => $this->actingAs($creator->user->refresh(), 'sanctum')->getJson('/api/v1/profiles/'.$creator->user->username)->json('next_status');

        $this->assertSame(['from' => 'Member', 'to' => 'Insider', 'share' => 0], $bar());
        $rate(4, 5);
        $this->assertSame(80, $bar()['share']);
        $rate(6, 5);
        $this->assertSame('insider', Reputation::forCreator($creator->refresh())['status']);
        $this->assertSame(['from' => 'Insider', 'to' => 'Club', 'share' => 50], $bar());

        // Whatever comes after, it is theirs (user decision 2026-12-30).
        $rate(10, 1);
        $now = Reputation::forCreator($creator->refresh());
        $this->assertSame(['insider', 50], [$now['status'], $now['score']]);
        $this->assertSame(1, (int) $creator->status_rank);
        // Enough of them, but not rated well enough: never quite full.
        $this->assertSame(95, $bar()['share']);

        // Only an admin can set a lower one, by hand; back on automatic it is what was reached.
        $creator->forceFill(['status_override' => 'member'])->save();
        $this->assertSame('member', Reputation::forCreator($creator)['status']);
        $creator->forceFill(['status_override' => null])->save();
        $this->assertSame('insider', Reputation::forCreator($creator)['status']);

        // Nobody else sees the bar, and the highest has none.
        $this->actingAs($brands[0]->user, 'sanctum')->getJson('/api/v1/profiles/'.$creator->user->username)->assertOk()->assertJsonPath('next_status', null);
        $creator->forceFill(['status_override' => 'city_elite'])->save();
        $this->assertNull($bar());
    }
}
