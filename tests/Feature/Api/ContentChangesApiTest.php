<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Advertisement content review: approve, or send back with a note and resubmit. */
class ContentChangesApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
    }

    private function delivered(string $type): Collaboration
    {
        $offer = $this->makeOffer($this->brand);
        $offer->forceFill(['collaboration_type' => $type])->save();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->setTime(23, 59), 'capacity' => 1, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $c = $machine->request($this->creator, $offer, $slot);
        $machine->accept($c, $this->brand->user);
        $pass = $machine->issuePass($c, $this->creator->user);
        $machine->checkIn($c, $this->brand->user, $pass['pin']);

        return $machine->deliver($c, $this->creator->user, ['https://instagram.com/p/first'], 'Posted the reel');
    }

    public function test_the_brand_sends_an_advertisement_back_and_the_creator_resubmits(): void
    {
        $c = $this->delivered('advertisement');

        Sanctum::actingAs($this->brand->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertOk()
            ->assertJsonPath('content_approval', true)
            ->assertJsonPath('delivery.note', 'Posted the reel')
            ->assertJsonPath('available_actions', ['approve', 'request_changes', 'rate']);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => ''])->assertStatus(422);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => '  Please tag our account.  '])->assertOk()
            ->assertJsonPath('status', 'checked_in')
            ->assertJsonPath('changes.note', 'Please tag our account.')
            ->assertJsonPath('changes.open', true);

        $this->assertTrue(AppNotification::query()->where('user_id', $this->creator->user_id)->where('type', 'v2_changes_requested')
            ->where('body', 'Please tag our account.')->exists());

        Sanctum::actingAs($this->creator->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")
            ->assertJsonPath('available_actions', ['deliver'])
            ->assertJsonPath('delivery.url', 'https://instagram.com/p/first')
            ->assertJsonPath('events.5.type', 'changes_requested')
            ->assertJsonPath('events.5.note', 'Please tag our account.');
        $this->postJson("/api/v1/collaborations/{$c->code}/delivery", ['url' => 'https://instagram.com/p/second'])->assertOk()
            ->assertJsonPath('status', 'delivered')
            ->assertJsonPath('delivery.rounds', 2)
            ->assertJsonPath('changes.open', false);

        $this->assertTrue(AppNotification::query()->where('user_id', $this->brand->user_id)->where('title', 'like', '%resubmitted%')->exists());

        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/approve")->assertOk()->assertJsonPath('status', 'completed');

        // Admin sees the request and its note in the booking's history.
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get("/admin/collaborations/{$c->code}")->assertOk()
            ->assertSee('Changes asked')->assertSee('Please tag our account.')->assertSee('round 2');
    }

    public function test_a_review_is_sent_back_only_because_something_agreed_is_missing(): void
    {
        $c = $this->delivered('review');

        Sanctum::actingAs($this->brand->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")
            ->assertJsonPath('content_approval', false)
            ->assertJsonPath('available_actions', ['request_changes', 'rate']);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'The second link is missing'])
            ->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertTrue(AppNotification::query()->where('user_id', $this->creator->user_id)->where('title', 'like', '%something is missing')->exists());
    }

    public function test_only_the_brand_and_only_while_delivered(): void
    {
        $c = $this->delivered('advertisement');

        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'Myself'])->assertForbidden();

        Sanctum::actingAs($this->makeBrand()->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'Not mine'])->assertNotFound();

        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'Tag us'])->assertOk();
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'Again'])
            ->assertStatus(409)->assertJsonPath('error.code', 'invalid_transition');
    }

    public function test_attendance_completes_at_check_in_with_no_delivery_step(): void
    {
        $offer = $this->makeOffer($this->brand);
        $offer->forceFill(['collaboration_type' => 'attendance'])->save();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->setTime(23, 59), 'capacity' => 1, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $c = $machine->request($this->creator, $offer, $slot);
        $machine->accept($c, $this->brand->user);
        $pass = $machine->issuePass($c, $this->creator->user);
        $c = $machine->checkIn($c, $this->brand->user, $pass['pin']);

        $this->assertSame('completed', $c->status->value);
        $this->assertNotNull($c->completed_at);
        $this->assertNotContains('deliver', $c->availableActionsFor($this->creator->user));
        $this->assertContains('rate', $c->availableActionsFor($this->creator->user));
    }
}
