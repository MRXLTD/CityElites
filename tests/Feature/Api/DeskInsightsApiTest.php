<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\ThreadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The Desk's figures: reach, approval rate, response time, this week, completed, top invitations. */
class DeskInsightsApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_an_empty_desk_has_no_rates_to_show(): void
    {
        $brand = $this->makeBrand();
        Sanctum::actingAs($brand->user);

        $this->getJson('/api/v1/house/desk')->assertOk()
            ->assertJsonPath('insights.total_reach', 0)
            ->assertJsonPath('insights.approval_rate', null)
            ->assertJsonPath('insights.response_minutes', null)
            ->assertJsonPath('insights.top_invitations', [])
            ->assertJsonPath('next', null)->assertJsonPath('next_photo_url', null)->assertJsonPath('rating', null);
    }

    public function test_the_desk_says_who_comes_next(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $machine = app(CollaborationMachine::class);
        $book = function (int $days) use ($offer, $machine) {
            $creator = $this->makeInfluencer(20000);
            $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays($days), 'capacity' => 10, 'party_size_max' => 2]);
            $c = $machine->request($creator, $offer, $slot);
            $machine->accept($c, $offer->brandProfile->user);

            return $c;
        };
        $book(9);
        $sooner = $book(3);
        Sanctum::actingAs($brand->user);
        $this->getJson('/api/v1/house/desk')->assertOk()->assertJsonPath('next.id', $sooner->id)->assertJsonPath('arrivals', []);

        // On the day it is the first arrival.
        $this->travel(3)->days();
        $this->getJson('/api/v1/house/desk')->assertOk()->assertJsonPath('next.id', $sooner->id)->assertJsonPath('arrivals.0.id', $sooner->id);
    }

    public function test_the_figures_come_from_the_brands_own_bookings(): void
    {
        $brand = $this->makeBrand();
        $quiet = $this->makeOffer($brand);
        $popular = $this->makeOffer($brand);
        $slot = fn ($offer) => OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 10, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $popularSlot = $slot($popular);

        $big = $this->makeInfluencer(120000);
        $small = $this->makeInfluencer(8000);
        $declined = $this->makeInfluencer(900000);

        $a = $machine->accept($machine->request($big, $popular, $popularSlot), $brand->user);
        $machine->accept($machine->request($small, $popular, $popularSlot), $brand->user);
        $machine->decline($machine->request($declined, $popular, $popularSlot), $brand->user);
        $machine->request($this->makeInfluencer(), $quiet, $slot($quiet)); // undecided
        // Another brand's bookings never count.
        $other = $this->makeBrand();
        $theirs = $this->makeOffer($other);
        $machine->accept($machine->request($this->makeInfluencer(5000000), $theirs, $slot($theirs)), $other->user);

        // The creator writes, the brand answers 90 minutes later.
        $this->travelTo(now()->setTime(10, 0));
        app(ThreadService::class)->send($a, $big->user, 'Hello!');
        $this->travel(90)->minutes();
        app(ThreadService::class)->send($a, $brand->user, 'Welcome!');

        Sanctum::actingAs($brand->user);
        $this->getJson('/api/v1/house/desk')->assertOk()
            ->assertJsonPath('insights.total_reach', 128000)
            ->assertJsonPath('insights.approval_rate', 67)
            ->assertJsonPath('insights.response_minutes', 90)
            ->assertJsonPath('insights.requests_this_week', 4)
            ->assertJsonPath('insights.completed', 0)
            ->assertJsonCount(2, 'insights.top_invitations')
            ->assertJsonPath('insights.top_invitations.0.code', $popular->code)
            ->assertJsonPath('insights.top_invitations.0.requests', 3)
            ->assertJsonIsArray('insights.top_invitations.0.images')
            ->assertJsonPath('insights.top_invitations.1.code', $quiet->code)
            ->assertJsonPath('insights.top_invitations.1.requests', 1);
    }

    public function test_only_the_three_most_requested_invitations_are_listed(): void
    {
        $brand = $this->makeBrand();
        $machine = app(CollaborationMachine::class);
        $codes = [];
        foreach ([1, 3, 2, 4] as $requests) {
            $offer = $this->makeOffer($brand);
            $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 10, 'party_size_max' => 2]);
            foreach (range(1, $requests) as $_) {
                $machine->request($this->makeInfluencer(), $offer, $slot);
            }
            $codes[$requests] = $offer->code;
        }

        Sanctum::actingAs($brand->user);
        $top = $this->getJson('/api/v1/house/desk')->assertOk()->json('insights.top_invitations');
        $this->assertSame([$codes[4], $codes[3], $codes[2]], array_column($top, 'code'));
        $this->assertSame([4, 3, 2], array_column($top, 'requests'));
    }
}
