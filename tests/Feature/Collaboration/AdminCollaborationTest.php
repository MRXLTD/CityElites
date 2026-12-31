<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class AdminCollaborationTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_admins_can_list_view_and_force_cancel_and_the_slot_waitlist_promotes(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 1, 'party_size_max' => 1]);
        $machine = app(CollaborationMachine::class);
        $first = $machine->accept($machine->request($this->makeInfluencer(), $offer, $slot), $brand->user);
        $waiting = $machine->request($this->makeInfluencer(), $offer, $slot);
        $this->assertSame(Status::Waitlisted, $waiting->status);

        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin/collaborations')->assertOk()->assertSee('Bookings')->assertSee($brand->business_name);
        $this->actingAs($admin)->get('/admin/collaborations?status=confirmed')->assertOk()->assertSee($first->influencer->user->displayName());
        $this->actingAs($admin)->get("/admin/collaborations/{$first->code}")->assertOk()->assertSee('Cancel booking');

        $this->actingAs($admin)->post("/admin/collaborations/{$first->code}/cancel", ['reason' => 'Brand closed'])
            ->assertRedirect()->assertSessionHas('admin_success');

        $this->assertSame(Status::Cancelled, $first->fresh()->status);
        $this->assertSame('admin', $first->fresh()->cancelled_by);
        $this->assertSame(Status::Requested, $waiting->fresh()->status);
        $this->actingAs($admin)->get("/admin/collaborations/{$first->code}")->assertOk()->assertSee('Brand closed')->assertDontSee('Cancel booking</button>', false);
    }

    public function test_only_admins_reach_the_pages_and_only_admins_can_override(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $creator = $this->makeInfluencer();
        $c = app(CollaborationMachine::class)->request($creator, $offer, OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 1]));

        $this->actingAs($brand->user)->get('/admin/collaborations')->assertRedirect('/admin');
        $this->actingAs($creator->user)->post("/admin/collaborations/{$c->code}/cancel", ['reason' => 'x y z'])->assertRedirect('/admin');

        $this->expectException(\App\Domain\Collaboration\CollaborationException::class);
        app(CollaborationMachine::class)->adminCancel($c, $brand->user, 'nope');
    }
}
