<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\CollaborationTransitioned;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class CollaborationMachineTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private CollaborationMachine $machine;

    private BrandProfile $brand;

    private Offer $offer;

    private InfluencerProfile $creator;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->machine = app(CollaborationMachine::class);
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->creator = $this->makeInfluencer();
    }

    /** Later today, stable whatever the clock says (timestamp(0) rounds, so no fractions). */
    private function laterToday()
    {
        return now()->setTime(23, 59, 0);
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

    private function brandUser()
    {
        return $this->brand->user;
    }

    private function request(?OfferSlot $slot = null, ?InfluencerProfile $creator = null): Collaboration
    {
        return $this->machine->request($creator ?? $this->creator, $this->offer, $slot ?? $this->slot());
    }

    private function reason(callable $fn): string
    {
        try {
            $fn();
        } catch (CollaborationException $e) {
            return $e->reason;
        }

        return 'no exception';
    }

    public function test_a_request_starts_as_requested_and_logs_an_event(): void
    {
        Event::fake([CollaborationTransitioned::class]);

        $c = $this->request();

        $this->assertSame(Status::Requested, $c->status);
        $this->assertSame('influencer', $c->initiated_by);
        $this->assertSame(['requested'], $c->events->pluck('type')->all());
        Event::assertDispatched(CollaborationTransitioned::class);
    }

    public function test_one_active_request_per_creator_per_invitation(): void
    {
        $slot = $this->slot(['capacity' => 3]);
        $this->request($slot);

        $this->assertSame('already_requested', $this->reason(fn () => $this->request($slot)));
    }

    public function test_a_declined_creator_can_ask_again(): void
    {
        $slot = $this->slot(['capacity' => 3]);
        $first = $this->request($slot);
        $this->machine->decline($first, $this->brandUser());

        $second = $this->request($slot);
        $this->assertSame(Status::Requested, $second->status);
    }

    public function test_ineligible_creators_are_blocked_with_reasons_unless_the_offer_allows_it(): void
    {
        $this->offer->forceFill(['allow_ineligible_to_apply' => false, 'min_followers' => 999999])->save();

        try {
            $this->request();
            $this->fail('Expected NotEligible');
        } catch (CollaborationException $e) {
            $this->assertSame('not_eligible', $e->reason);
            $this->assertFalse($e->context['reasons']['followers']['ok']);
            $this->assertSame(999999, $e->context['reasons']['followers']['need']);
        }
    }

    public function test_only_the_receiving_party_can_accept_or_decline(): void
    {
        $c = $this->request();

        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->accept($c, $this->creator->user)));
        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->accept($c, $this->makeBrand()->user)));
        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->decline($c, $this->creator->user)));

        $accepted = $this->machine->accept($c, $this->brandUser());
        $this->assertSame(Status::Confirmed, $accepted->status);
        $this->assertNotNull($accepted->confirmed_at);
    }

    public function test_a_brand_invite_is_decided_by_the_creator_not_the_brand(): void
    {
        $c = $this->machine->invite($this->brandUser(), $this->creator, $this->offer, $this->slot());

        $this->assertSame('brand', $c->initiated_by);
        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->accept($c, $this->brandUser())));
        $this->assertSame(Status::Confirmed, $this->machine->accept($c, $this->creator->user)->status);
    }

    public function test_a_brand_cannot_invite_for_someone_elses_offer(): void
    {
        $other = $this->makeBrand();

        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->invite($other->user, $this->creator, $this->offer, $this->slot())));
    }

    public function test_capacity_is_enforced_waitlisted_and_promoted_when_a_place_frees(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $second = $this->makeInfluencer();

        $first = $this->request($slot);
        $this->machine->accept($first, $this->brandUser());

        $waiting = $this->machine->request($second, $this->offer, $slot);
        $this->assertSame(Status::Waitlisted, $waiting->status);

        // A waitlisted request can't be accepted until promoted.
        $this->assertSame('invalid_transition', $this->reason(fn () => $this->machine->accept($waiting, $this->brandUser())));

        $this->machine->cancel($first, $this->creator->user, 'plans changed');

        $this->assertSame(Status::Requested, $waiting->fresh()->status);
        $this->assertContains('promoted', $waiting->fresh()->events->pluck('type')->all());
    }

    public function test_accepting_into_a_full_slot_fails(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $a = $this->request($slot);
        $b = $this->machine->request($this->makeInfluencer(), $this->offer, $slot);
        $this->assertSame(Status::Requested, $b->status);

        $this->machine->accept($a, $this->brandUser());

        $this->assertSame('slot_full', $this->reason(fn () => $this->machine->accept($b, $this->brandUser())));
    }

    /** Gives the creator a niche and platform that match the offer, and the minimum followers. */
    private function makeEligible(): void
    {
        $niche = \App\Models\ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
        $this->offer->campaign->niches()->create(['content_niche_id' => $niche->id]);
        $this->offer->platforms()->create(['platform' => 'instagram']);
        $this->creator->niches()->create(['content_niche_id' => $niche->id]);
        $this->offer->unsetRelation('campaign');
        $this->offer->unsetRelation('platforms');
    }

    public function test_instant_book_confirms_immediately_for_eligible_creators(): void
    {
        $this->makeEligible();
        $slot = $this->slot(['instant_book' => true, 'capacity' => 2]);

        $c = $this->request($slot);

        $this->assertSame(Status::Confirmed, $c->status);
        $this->assertTrue($c->events->first()->payload['instant']);
    }

    public function test_instant_book_is_not_given_to_ineligible_creators(): void
    {
        $slot = $this->slot(['instant_book' => true, 'capacity' => 2]);

        $this->assertSame(Status::Requested, $this->request($slot)->status);
    }

    public function test_instant_book_respects_the_minimum_tier(): void
    {
        $this->makeEligible();
        $slot = $this->slot(['instant_book' => true, 'instant_min_tier' => 'club', 'capacity' => 2]);

        $this->assertSame(Status::Requested, $this->request($slot)->status);
    }

    public function test_cancelling_flags_a_late_cancellation_and_blocks_terminal_changes(): void
    {
        $slot = $this->slot(['starts_at' => now()->addHours(5)]);
        $c = $this->request($slot);
        $c = $this->machine->accept($c, $this->brandUser());

        $c = $this->machine->cancel($c, $this->brandUser(), 'kitchen closed');

        $this->assertSame(Status::Cancelled, $c->status);
        $this->assertSame('brand', $c->cancelled_by);
        $this->assertTrue($c->events->last()->payload['late']);
        $this->assertSame('invalid_transition', $this->reason(fn () => $this->machine->accept($c, $this->brandUser())));
        $this->assertSame('invalid_transition', $this->reason(fn () => $this->machine->cancel($c, $this->creator->user)));
    }

    public function test_strangers_cannot_cancel(): void
    {
        $c = $this->request();

        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->cancel($c, $this->makeBrand()->user)));
    }

    private function confirmedToday(): Collaboration
    {
        $slot = $this->slot(['starts_at' => $this->laterToday()]);
        $this->offer->forceFill(['visit_window_end' => now()->addDays(2)->toDateString()])->save();

        return $this->machine->accept($this->request($slot), $this->brandUser());
    }

    public function test_the_pass_only_works_on_the_day_and_only_for_the_creator(): void
    {
        $later = $this->machine->accept($this->request(), $this->brandUser());
        $this->assertSame('pass_not_today', $this->reason(fn () => $this->machine->issuePass($later, $this->creator->user)));

        $today = $this->confirmedToday2();
        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->issuePass($today, $this->brandUser())));
    }

    /** A second confirmed booking today, for a different creator (keeps one active request per creator). */
    private function confirmedToday2(): Collaboration
    {
        $creator = $this->makeInfluencer();
        $slot = $this->slot(['starts_at' => $this->laterToday(), 'capacity' => 5]);

        return $this->machine->accept($this->machine->request($creator, $this->offer, $slot), $this->brandUser());
    }

    public function test_check_in_with_the_member_card_then_delivery_and_approval(): void
    {
        $c = $this->confirmedToday();
        $card = $this->creator->user->code;

        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->checkInByCard($c, $this->makeBrand()->user, $card)));
        $this->assertSame('pass_wrong_card', $this->reason(fn () => $this->machine->checkInByCard($c, $this->brandUser(), $this->makeInfluencer()->user->code)));

        $c = $this->machine->checkInByCard($c, $this->brandUser(), strtolower($card));
        $this->assertSame(Status::CheckedIn, $c->status);

        $this->assertSame('missing_proof', $this->reason(fn () => $this->machine->deliver($c, $this->creator->user)));
        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->deliver($c, $this->brandUser(), 'https://x.test')));

        $c = $this->machine->deliver($c, $this->creator->user, 'https://instagram.com/reel/abc');
        $this->assertSame(Status::Delivered, $c->status);

        $this->assertSame('forbidden', $this->reason(fn () => $this->machine->approve($c, $this->creator->user)));
        $c = $this->machine->approve($c, $this->brandUser());

        $this->assertSame(Status::Completed, $c->status);
        $this->assertSame(
            ['requested', 'confirmed', 'checked_in', 'delivered', 'completed'],
            $c->events->pluck('type')->all(),
        );
    }

    public function test_check_in_with_the_pin_works_too(): void
    {
        $c = $this->confirmedToday();
        $pass = $this->machine->issuePass($c, $this->creator->user);

        $this->assertSame(Status::CheckedIn, $this->machine->checkIn($c, $this->brandUser(), $pass['pin'])->status);
    }

    public function test_an_expired_pass_is_rejected(): void
    {
        $c = $this->confirmedToday();
        $this->machine->issuePass($c, $this->creator->user);
        Collaboration::query()->whereKey($c->id)->update(['pass_expires_at' => now()->subMinute()]);

        $this->assertSame('pass_expired', $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), '0000')));
    }

    public function test_five_wrong_codes_burn_the_pass(): void
    {
        $c = $this->confirmedToday();
        $pass = $this->machine->issuePass($c, $this->creator->user);
        $wrong = $pass['pin'] === '1111' ? '2222' : '1111';

        for ($i = 0; $i < 4; $i++) {
            $this->assertSame('pass_invalid', $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), $wrong)));
        }
        $this->assertSame('pass_locked', $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), $wrong)));

        // The right code no longer works: a new pass is needed.
        $this->assertSame('pass_expired', $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), $pass['pin'])));
    }

    public function test_check_in_attempts_are_rate_limited(): void
    {
        $c = $this->confirmedToday();
        $this->machine->issuePass($c, $this->creator->user);
        config(['collaboration.checkin_attempts_per_minute' => 3, 'collaboration.pass_max_misses' => 99]);

        for ($i = 0; $i < 3; $i++) {
            $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), '0000'));
        }

        $this->assertSame('too_many_attempts', $this->reason(fn () => $this->machine->checkIn($c, $this->brandUser(), '0000')));
    }

    public function test_the_sweep_flags_no_shows_expires_stale_requests_and_auto_releases(): void
    {
        // Confirmed, slot ended, no check-in -> no-show.
        $noShowSlot = $this->slot(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2), 'capacity' => 5]);
        $noShow = $this->machine->accept($this->request($noShowSlot), $this->brandUser());

        // Requested, slot already started -> expired.
        $staleCreator = $this->makeInfluencer();
        $staleSlot = $this->slot(['starts_at' => now()->addDays(2), 'capacity' => 5]);
        $stale = $this->machine->request($staleCreator, $this->offer, $staleSlot);

        // Delivered long ago -> auto released.
        $quietCreator = $this->makeInfluencer();
        $quietSlot = $this->slot(['starts_at' => now()->addDays(4), 'capacity' => 5]);
        $quiet = $this->machine->accept($this->machine->request($quietCreator, $this->offer, $quietSlot), $this->brandUser());
        Collaboration::query()->whereKey($quiet->id)->update(['status' => 'delivered', 'delivered_at' => now()->subDays(8)]);

        $counts = $this->machine->sweep(now()->addDays(2)->addHours(3));

        $this->assertSame(['no_show' => 1, 'expired' => 1, 'reschedules_lapsed' => 0, 'auto_released' => 1], $counts);
        $this->assertSame(Status::NoShow, $noShow->fresh()->status);
        $this->assertSame(Status::Expired, $stale->fresh()->status);
        $this->assertSame(Status::Completed, $quiet->fresh()->status);
        $this->assertContains('auto_released', $quiet->fresh()->events->pluck('type')->all());

        // Idempotent: a second sweep changes nothing.
        $this->assertSame(['no_show' => 0, 'expired' => 0, 'reschedules_lapsed' => 0, 'auto_released' => 0], $this->machine->sweep(now()->addDays(2)->addHours(3)));
    }

    public function test_the_database_refuses_two_active_requests_even_if_the_check_is_bypassed(): void
    {
        $slot = $this->slot(['capacity' => 3]);
        $this->request($slot);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Collaboration::query()->create([
            'offer_id' => $this->offer->id,
            'offer_slot_id' => $slot->id,
            'influencer_profile_id' => $this->creator->id,
            'brand_profile_id' => $this->brand->id,
            'status' => Status::Requested,
        ]);
    }

    public function test_every_booking_needs_a_date(): void
    {
        $this->assertSame('not_bookable', $this->reason(fn () => $this->machine->request($this->creator, $this->offer, null)));
        $this->assertSame('not_bookable', $this->reason(fn () => $this->machine->invite($this->brandUser(), $this->creator, $this->offer, null)));
    }

    public function test_a_brand_cannot_invite_into_a_full_date(): void
    {
        $slot = $this->slot(['capacity' => 1]);
        $this->machine->accept($this->request($slot), $this->brandUser());

        // A creator asking for a full date joins the waitlist...
        $this->assertSame(Status::Waitlisted, $this->request($slot, $this->makeInfluencer())->status);
        // ...but a brand invite there would be a waitlist place the creator could never accept.
        $this->assertSame('slot_full', $this->reason(fn () => $this->machine->invite($this->brandUser(), $this->makeInfluencer(), $this->offer, $slot)));
    }

    public function test_a_request_whose_date_has_started_cannot_be_accepted(): void
    {
        $slot = $this->slot(['starts_at' => now()->addHour()]);
        $c = $this->request($slot);
        $slot->forceFill(['starts_at' => now()->subMinute()])->save();

        $this->assertSame('not_bookable', $this->reason(fn () => $this->machine->accept($c->fresh(), $this->brandUser())));
    }

    public function test_the_sweep_drops_a_reschedule_whose_date_has_started(): void
    {
        $c = $this->machine->accept($this->request($this->slot(['starts_at' => now()->addDays(5)])), $this->brandUser());
        $proposed = $this->slot(['starts_at' => now()->addDays(2)]);
        $this->machine->proposeReschedule($c, $this->creator->user, $proposed->id);

        $counts = $this->machine->sweep(now()->addDays(2)->addMinute());

        $this->assertSame(1, $counts['reschedules_lapsed']);
        $c->refresh();
        $this->assertNull($c->proposed_slot_id);
        $this->assertSame(Status::Confirmed, $c->status);
        $this->assertContains('reschedule_lapsed', $c->events->pluck('type')->all());
        $this->assertNotContains('accept_reschedule', $c->availableActionsFor($this->brandUser()));
    }

    public function test_an_unanswered_invite_tells_both_sides_when_it_expires(): void
    {
        $c = $this->machine->invite($this->brandUser(), $this->creator, $this->offer, $this->slot(['starts_at' => now()->addHour()]));
        $this->machine->sweep(now()->addHours(2));
        $this->assertSame(Status::Expired, $c->refresh()->status);
        $titles = \App\Models\AppNotification::query()->where('type', 'v2_expired')->pluck('title', 'user_id');
        $this->assertSame('An invitation expired', $titles[$this->creator->user_id]);
        $this->assertSame('Your invitation expired', $titles[$this->brandUser()->id]);
    }
}
