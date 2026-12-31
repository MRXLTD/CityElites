<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Notices\Waiting;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use App\Services\EligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The booking rules the user decided on 2026-12-25. */
class BookingRulesTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        // Midday: a visit in five minutes is still today, whenever this runs.
        $this->travelTo(now()->setTime(12, 0));
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->offer->forceFill(['collaboration_type' => 'review'])->save();
        $this->creator = $this->makeInfluencer();
        $this->machine = app(CollaborationMachine::class);
    }

    private function slot(array $with = []): OfferSlot
    {
        return OfferSlot::query()->create($with + ['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(5), 'capacity' => 5, 'party_size_max' => 3]);
    }

    private function booked(array $slot = [], ?InfluencerProfile $creator = null): Collaboration
    {
        return $this->machine->accept($this->machine->request($creator ?? $this->creator, $this->offer->fresh(), $this->slot($slot)), $this->brand->user);
    }

    /** Visited and delivered: ready to be rated. */
    private function delivered(?InfluencerProfile $creator = null): Collaboration
    {
        $c = $this->booked([], $creator);
        $c->forceFill(['status' => Status::CheckedIn, 'checked_in_at' => now(), 'deliver_by' => now()->addDays(14)])->save();

        return $this->machine->deliver($c, ($creator ?? $this->creator)->user, ['https://instagram.com/p/one']);
    }

    private function reason(callable $do): ?string
    {
        try {
            $do();
        } catch (CollaborationException $e) {
            return $e->context['why'] ?? $e->reason;
        }

        return null;
    }

    private function told(User $user, string $type): int
    {
        return AppNotification::query()->where('user_id', $user->id)->where('type', "v2_{$type}")->count();
    }

    public function test_a_booking_keeps_its_terms_until_the_creator_accepts_new_ones(): void
    {
        $url = '/api/v1/house/invitations/'.$this->offer->code;
        $agreed = $this->offer->brand_brief;
        $booked = $this->booked();
        $undecided = $this->machine->request($this->makeInfluencer(), $this->offer->fresh(), $this->slot());

        $new = str_repeat('Two reels and five stories please. ', 2);
        Sanctum::actingAs($this->brand->user);
        $this->patchJson($url, ['brief' => $new])->assertOk();

        // Undecided: the new terms at once. Booked: asked, and nothing changes until they say so.
        $this->assertSame(trim($new), trim($undecided->fresh()->agreed()['brief']));
        $this->getJson("/api/v1/collaborations/{$booked->code}")->assertJsonPath('terms_waiting', true)->assertJsonPath('terms_change', null);
        Sanctum::actingAs($this->creator->user);
        $this->getJson("/api/v1/collaborations/{$booked->code}")->assertJsonPath('offer.brief', $agreed)
            ->assertJsonPath('terms_change.changed', ['brief'])->assertJsonFragment(['accept_terms']);
        $this->assertSame(1, $this->told($this->creator->user, 'terms_proposed'));

        $this->postJson("/api/v1/collaborations/{$booked->code}/terms", ['accept' => false])->assertOk()->assertJsonPath('offer.brief', $agreed)->assertJsonPath('terms_change', null);
        $this->assertSame(1, $this->told($this->brand->user, 'terms_kept'));
        $this->postJson("/api/v1/collaborations/{$booked->code}/terms", ['accept' => true])->assertStatus(409);

        // Asked again after another change, they accept.
        Sanctum::actingAs($this->brand->user);
        $this->patchJson($url, ['deliver_days' => 21])->assertOk();
        $this->postJson("/api/v1/collaborations/{$booked->code}/terms", ['accept' => true])->assertStatus(403);
        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$booked->code}/terms", ['accept' => true])->assertOk()->assertJsonPath('offer.deliver_days', 21)->assertJsonPath('offer.brief', trim($new));
        $this->assertDatabaseHas('app_notifications', ['type' => 'v2_terms_accepted', 'url' => "/inbox/{$booked->code}"]);

        // Whom it does not concern: a new title or minimum asks nobody.
        Sanctum::actingAs($this->brand->user);
        $this->patchJson($url, ['title' => 'Another name', 'repeat_allowed' => true])->assertOk();
        $this->assertNull($booked->fresh()->terms_proposed);
    }

    public function test_content_has_a_deadline_and_then_the_brand_decides(): void
    {
        $this->offer->forceFill(['deliver_days' => 3])->save();
        $c = $this->booked(['starts_at' => now()->addMinutes(5)]);
        $this->machine->checkInByCard($c, $this->brand->user, $this->creator->user->code);
        $c->refresh();
        $this->assertEqualsWithDelta(3 * 24, now()->diffInHours($c->deliver_by), 1);
        $this->assertNotContains('extend_delivery', $c->availableActionsFor($this->brand->user));

        $this->assertSame(1, $this->machine->sweep(now()->addDays(2)->addHour())['delivery_reminded']);
        $this->assertSame(1, $this->told($this->creator->user, 'delivery_reminder'));
        $this->assertSame(1, $this->machine->sweep(now()->addDays(3)->addHour())['delivery_overdue']);
        $this->assertSame(0, $this->machine->sweep(now()->addDays(3)->addHours(2))['delivery_overdue']);
        $this->assertContains('close_undelivered', $c->refresh()->availableActionsFor($this->brand->user));

        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/delivery/extend", ['days' => 7])->assertStatus(403);
        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/delivery/extend", ['days' => 7])->assertOk()->assertJsonPath('delivery_overdue', false);
        $this->postJson("/api/v1/collaborations/{$c->code}/delivery/close")->assertStatus(409);

        $this->machine->sweep(now()->addDays(8));
        $this->postJson("/api/v1/collaborations/{$c->code}/delivery/close")->assertOk()->assertJsonPath('status', 'not_delivered');
        $this->assertSame(1, $this->told($this->creator->user, 'not_delivered'));
        $this->assertSame(0, Reputation::forCreator($this->creator)['completed']);
    }

    public function test_after_an_unscanned_visit_the_brand_is_asked_and_then_the_creator(): void
    {
        $c = $this->booked(['starts_at' => now()->addHour()]);
        $this->assertSame([], array_filter($this->machine->sweep(now()->addHours(8))));
        $this->machine->sweep(now()->addHours(14));
        $c->refresh();
        $this->assertSame(Status::Confirmed, $c->status);
        $this->assertContains('arrived', $c->availableActionsFor($this->brand->user));
        $this->assertNotContains('arrived', $c->availableActionsFor($this->creator->user));
        $this->assertNotContains('cancel', $c->availableActionsFor($this->creator->user));
        $this->assertSame('visit_over', $this->reason(fn () => $this->machine->cancel($c, $this->creator->user)));
        $this->assertSame('invalid_transition', $this->reason(fn () => $this->machine->answerArrival($c, $this->creator->user, true)));

        // Three days of silence: the creator's word counts.
        $this->assertSame(1, $this->machine->sweep(now()->addDays(4))['asked_creator']);
        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/arrival", ['came' => true])->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertNotNull($c->refresh()->deliver_by);

        // Nobody answers at all: it closes and counts for nobody.
        $silent = $this->booked(['starts_at' => now()->addHour()], $this->makeInfluencer());
        $this->machine->sweep(now()->addHours(14));
        $this->machine->sweep(now()->addDays(4));
        $this->assertSame(1, $this->machine->sweep(now()->addDays(12))['unresolved']);
        $this->assertSame(Status::Expired, $silent->refresh()->status);
    }

    public function test_a_creator_objects_to_a_no_show_and_an_admin_settles_it(): void
    {
        $admin = $this->makeUser('admin');
        foreach (['attended' => 'checked_in', 'no-show' => 'no_show'] as $verdict => $ends) {
            $creator = $this->makeInfluencer();
            $c = $this->booked(['starts_at' => now()->addHour()], $creator);
            $this->machine->sweep(now()->addHours(14));
            Sanctum::actingAs($this->brand->user);
            $this->postJson("/api/v1/collaborations/{$c->code}/arrival", ['came' => false])->assertOk()->assertJsonPath('status', 'no_show');
            $this->postJson("/api/v1/collaborations/{$c->code}/objection", ['note' => 'Not mine to say'])->assertStatus(403);
            Sanctum::actingAs($creator->user);
            $this->getJson("/api/v1/collaborations/{$c->code}")->assertJsonFragment(['object']);
            $this->postJson("/api/v1/collaborations/{$c->code}/objection", ['note' => 'I was there at eight, the waiter saw me.'])->assertOk()->assertJsonPath('status', 'disputed');

            $this->actingAs($admin)->get(route('admin.collaborations.show', $c))->assertOk()->assertSee('the waiter saw me');
            $this->post(route("admin.collaborations.{$verdict}", $c), ['reason' => 'Checked with both'])->assertSessionHas('admin_success');
            $this->assertSame($ends, $c->refresh()->status->value);
            // Once settled there is nothing more to object to.
            $this->assertNotContains('object', $c->availableActionsFor($creator->user));
        }

        // Too late.
        $late = $this->booked(['starts_at' => now()->addHour()], $creator = $this->makeInfluencer());
        $late->forceFill(['status' => Status::NoShow, 'no_show_at' => now()->subDays(8)])->save();
        $this->assertSame('objection_closed', $this->reason(fn () => $this->machine->object($late, $creator->user, 'I was there')));
    }

    public function test_ratings_open_with_the_completion_and_close_after_seven_days(): void
    {
        $c = $this->booked();
        $c->forceFill(['status' => Status::CheckedIn, 'checked_in_at' => now()])->save();
        $this->assertNotContains('rate', $c->availableActionsFor($this->brand->user));
        $this->assertSame('invalid_transition', $this->reason(fn () => $this->machine->rate($c, $this->brand->user, 5)));

        $c = $this->machine->deliver($c, $this->creator->user, ['https://instagram.com/p/one']);
        $url = "/api/v1/collaborations/{$c->code}/rating";
        $this->assertNotContains('rate', $c->availableActionsFor($this->brand->user), 'nothing to rate before it is completed');
        $c = $this->machine->complete($c, $this->brand->user);
        Sanctum::actingAs($this->brand->user);
        $this->postJson($url, ['stars' => 6])->assertStatus(422);
        $this->postJson($url, ['stars' => 2, 'comment' => 'Arrived an hour late.'])->assertOk()->assertJsonPath('rating.my_stars', 2)->assertJsonPath('rating.their_stars', null);
        Sanctum::actingAs($this->creator->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertJsonPath('rating.their_stars', null)->assertJsonPath('rating.their_comment', null)->assertJsonPath('rating.revealed', false);
        $this->assertSame(0, Reputation::forCreator($this->creator)['rated']);

        // The creator never rates: after 7 days it is shown, and it counts.
        $this->assertSame(0, $this->machine->sweep(now()->addDays(6))['ratings_closed']);
        $this->assertSame(1, $this->machine->sweep(now()->addDays(7)->addHour())['ratings_closed']);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertJsonPath('rating.their_stars', 2)->assertJsonPath('rating.their_comment', 'Arrived an hour late.')->assertJsonPath('rating.revealed', true);
        $this->postJson($url, ['stars' => 5])->assertStatus(409)->assertJsonPath('error.code', 'rating_closed');
        $standing = Reputation::forCreator($this->creator);
        $this->assertSame([1, 0], [$standing['rated'], $standing['score']]);
    }

    public function test_a_brand_shows_its_average_from_three_ratings_on(): void
    {
        $profile = fn () => $this->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk();
        foreach ([5, 5, 4] as $n => $stars) {
            $profile()->assertJsonPath('rating.label', null);
            $creator = $this->makeInfluencer();
            $c = $this->machine->complete($this->delivered($creator), $this->brand->user);
            $this->machine->rate($c, $creator->user, $stars);
            $this->machine->rate($c, $this->brand->user, 5);
        }
        $profile()->assertJsonPath('rating.label', '4.7/5')->assertJsonPath('rating.count', 3);
        $this->assertSame(['5/5', '4/5', '3.7/5', '5/5'], array_map(Reputation::outOfFive(...), [5.0, 4.0, 3.66, 4.96]));
        $this->getJson('/api/v1/profiles/'.$creator->user->username)->assertJsonPath('rating', null);
    }

    public function test_the_number_on_bookings_is_what_waits_for_that_side(): void
    {
        $waiting = fn (User $u) => $this->actingAs($u)->getJson('/api/v1/inbox/summary')->assertOk()->json('bookings');
        $creator = $this->creator->user;
        $brand = $this->brand->user;
        $this->assertSame([0, 0], [$waiting($creator), $waiting($brand)]);

        $c = $this->machine->request($this->creator, $this->offer->fresh(), $slot = $this->slot());
        $this->assertSame([0, 1], [$waiting($creator), $waiting($brand)], 'a request waits for the brand');
        $this->machine->accept($c, $brand);
        $this->assertSame([0, 0], [$waiting($creator), $waiting($brand)], 'an answered one for nobody');

        // The number and the buttons follow the same rules, in every state.
        $asks = ['accept', 'arrived', 'accept_reschedule', 'deliver', 'request_changes', 'extend_delivery', 'accept_terms'];
        $clean = ['initiated_by' => 'influencer', 'arrival_asked_at' => null, 'arrival_asked_creator_at' => null, 'proposed_slot_id' => null, 'reschedule_by_user_id' => null, 'deliver_overdue_at' => null, 'terms_proposed' => null];
        $seen = 0;
        foreach (Status::cases() as $status) {
            foreach ([[], ['initiated_by' => 'brand'], ['arrival_asked_at' => now()], ['arrival_asked_at' => now(), 'arrival_asked_creator_at' => now()],
                ['proposed_slot_id' => $slot->id, 'reschedule_by_user_id' => $brand->id], ['proposed_slot_id' => $slot->id, 'reschedule_by_user_id' => $creator->id],
                ['deliver_overdue_at' => now()], ['terms_proposed' => ['guests_allowed' => 2]]] as $set) {
                $c->fresh()->forceFill([...$clean, ...$set, 'status' => $status])->saveQuietly();
                foreach ([$creator, $brand] as $user) {
                    $expected = array_intersect($asks, $c->fresh()->availableActionsFor($user)) === [] ? 0 : 1;
                    $this->assertSame($expected, Collaboration::query()->waitingFor($user)->count(), $status->value.' '.json_encode(array_keys($set)).' '.$user->account_type);
                    // Notifications say the same: the same bookings, each with the button for what can be done.
                    $rows = Waiting::for($user)->rows(collect());
                    $this->assertCount($expected, $rows);
                    foreach ($rows as $row) {
                        $does = ['request' => 'accept', 'visit' => 'arrived', 'date' => 'accept_reschedule', 'content' => 'request_changes', 'overdue' => 'extend_delivery', 'deliver' => 'deliver', 'terms' => 'accept_terms'][$row['kind']];
                        $this->assertContains($does, $c->fresh()->availableActionsFor($user), $status->value.' '.$row['kind']);
                    }
                    $seen += $expected;
                }
            }
        }
        $this->assertGreaterThan(20, $seen);
    }

    public function test_a_request_is_reminded_twice_and_expires_after_seven_days(): void
    {
        $c = $this->machine->request($this->creator, $this->offer, $this->slot(['starts_at' => now()->addDays(20)]));
        $this->assertSame(0, $this->machine->sweep(now()->addDay())['reminded']);
        $this->assertSame(1, $this->machine->sweep(now()->addDays(2)->addHour())['reminded']);
        $this->assertSame(0, $this->machine->sweep(now()->addDays(3))['reminded']);
        $this->assertSame(1, $this->machine->sweep(now()->addDays(5)->addHour())['reminded']);
        $this->assertSame(2, $this->told($this->brand->user, 'answer_reminder'));
        $this->assertSame(1, $this->machine->sweep(now()->addDays(7)->addHour())['expired']);
        $this->assertSame(1, $this->told($this->creator->user, 'expired'));

        // Closer dates have less time; an invitation from the brand has the same seven days.
        $soon = $this->slot(['starts_at' => now()->addDay()]);
        $this->assertTrue($this->machine->request($this->makeInfluencer(), $this->offer, $soon)->answer_by->equalTo($soon->starts_at));
        $this->assertEqualsWithDelta(7 * 24, now()->diffInHours($this->machine->invite($this->brand->user, $this->makeInfluencer(), $this->offer, $this->slot(['starts_at' => now()->addDays(20)]))->answer_by), 1);
    }

    public function test_three_late_cancellations_weigh_as_one_no_show(): void
    {
        foreach (range(1, 3) as $n) {
            $this->assertSame($n - 1, Reputation::lateCancels('influencer', $this->creator->id));
            $c = $this->booked(['starts_at' => now()->addHours(5)]);
            $this->assertTrue($c->wouldCancelLate());
            $this->machine->cancel($c, $this->creator->user);
        }
        $early = $this->booked(['starts_at' => now()->addDays(3)]);
        $this->assertFalse($early->wouldCancelLate());
        $this->machine->cancel($early, $this->creator->user);
        $this->assertSame(3, Reputation::lateCancels('influencer', $this->creator->id));
        $this->assertSame(0, Reputation::lateCancels('brand', $this->brand->id));
    }

    public function test_coming_back_needs_the_brands_leave_and_another_date(): void
    {
        $first = $this->delivered();
        $first->forceFill(['status' => Status::Completed, 'completed_at' => now()])->save();
        $again = $this->slot();
        $this->assertSame('already_been', $this->reason(fn () => $this->machine->request($this->creator, $this->offer->fresh(), $again)));

        $this->offer->forceFill(['repeat_allowed' => true])->save();
        $this->assertSame('same_date', $this->reason(fn () => $this->machine->request($this->creator, $this->offer->fresh(), $first->slot)));
        Sanctum::actingAs($this->creator->user);
        $this->getJson('/api/v1/invitations/'.$this->offer->code)->assertJsonPath('may_repeat', true);
        $c = $this->machine->request($this->creator, $this->offer->fresh(), $again);
        Sanctum::actingAs($this->brand->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertJsonPath('been_before', true);
    }

    /** Discover shows what one can ask for: what is theirs already is in Bookings (user decision 2026-12-31). */
    public function test_discover_leaves_out_what_a_creator_has_booked_until_they_may_come_again(): void
    {
        $c = $this->booked();
        $later = $this->slot();
        $listed = function (): bool {
            Sanctum::actingAs($this->creator->user);

            return in_array($this->offer->code, $this->getJson('/api/v1/invitations')->assertOk()->json('data.*.code'), true);
        };
        foreach ([Status::Requested, Status::Waitlisted, Status::Confirmed, Status::CheckedIn, Status::Delivered, Status::Completed] as $status) {
            $c->forceFill(['status' => $status])->save();
            $this->assertFalse($listed(), $status->value);
        }

        // Been there: again only if the brand allows it, and only with another date.
        $this->offer->forceFill(['repeat_allowed' => true])->save();
        $this->assertTrue($listed());
        $later->delete();
        $this->assertFalse($listed());

        // Came to nothing: it can be asked for again.
        foreach ([Status::Cancelled, Status::Expired, Status::Declined] as $status) {
            $c->forceFill(['status' => $status])->save();
            $this->assertTrue($listed(), $status->value);
        }
    }

    /** The booking's button "Request again" (user decision 2026-12-31). */
    public function test_a_booking_that_is_over_can_be_requested_again_where_the_brand_allows_it(): void
    {
        $c = $this->booked();
        $later = $this->slot();
        $again = function (Status $status) use ($c): bool {
            $c->forceFill(['status' => $status])->save();
            Sanctum::actingAs($this->creator->user);

            return $this->getJson("/api/v1/collaborations/{$c->code}")->assertOk()->json('may_ask_again');
        };
        $over = [Status::Completed, Status::Cancelled, Status::NoShow];
        foreach ($over as $status) {
            $this->assertFalse($again($status), $status->value.' without the brand\'s leave');
        }

        $this->offer->forceFill(['repeat_allowed' => true])->save();
        foreach ($over as $status) {
            $this->assertTrue($again($status), $status->value);
        }
        foreach ([Status::Requested, Status::Confirmed, Status::Delivered, Status::Declined] as $status) {
            $this->assertFalse($again($status), $status->value);
        }
        // The brand never sees it.
        $c->forceFill(['status' => Status::Completed])->save();
        Sanctum::actingAs($this->brand->user);
        $this->getJson("/api/v1/collaborations/{$c->code}")->assertJsonPath('may_ask_again', false);

        // One is under way already.
        $other = $this->machine->request($this->creator, $this->offer->fresh(), $later);
        $this->assertFalse($again(Status::Completed));
        $other->delete();
        $this->assertTrue($again(Status::Completed));
        // The invitation has ended, or has no date left.
        $this->offer->forceFill(['status' => 'ended'])->save();
        $this->assertFalse($again(Status::Completed));
        $this->offer->forceFill(['status' => 'active'])->save();
        $later->delete();
        $this->assertFalse($again(Status::Completed));
    }

    public function test_a_closed_date_takes_no_requests_and_keeps_its_bookings(): void
    {
        $c = $this->booked();
        Sanctum::actingAs($this->brand->user);
        $this->putJson("/api/v1/house/slots/{$c->offer_slot_id}/closed", ['closed' => true])->assertOk()->assertJsonFragment(['closed' => true]);
        $this->assertSame(Status::Confirmed, $c->refresh()->status);
        $this->assertSame('slot_unavailable', $this->reason(fn () => $this->machine->request($this->makeInfluencer(), $this->offer, $c->slot->fresh())));
        $this->putJson("/api/v1/house/slots/{$c->offer_slot_id}/closed", ['closed' => false])->assertOk();
        $this->assertSame(Status::Requested, $this->machine->request($this->makeInfluencer(), $this->offer, $c->slot->fresh())->status);
        Sanctum::actingAs($this->makeBrand()->user);
        $this->putJson("/api/v1/house/slots/{$c->offer_slot_id}/closed", ['closed' => true])->assertStatus(404);
    }

    public function test_a_review_completes_by_itself_unless_something_agreed_is_missing(): void
    {
        $c = $this->delivered();
        $this->assertSame(['complete', 'request_changes'], $c->availableActionsFor($this->brand->user));
        $this->assertSame(0, $this->machine->sweep(now()->addDays(2))['auto_released']);
        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$c->code}/changes", ['note' => 'The link to the second post is missing.'])->assertOk()->assertJsonPath('status', 'checked_in');
        $this->machine->deliver($c->refresh(), $this->creator->user, ['https://instagram.com/p/two']);
        $this->assertSame(1, $this->machine->sweep(now()->addDays(3)->addHour())['auto_released']);
        $this->assertSame(Status::Completed, $c->refresh()->status);
    }

    /** The list, the request and the count of everybody who fits: one answer. */
    public function test_who_fits_an_invitation_is_the_same_everywhere(): void
    {
        [$food, $music] = array_map(fn (string $n) => ContentNiche::query()->create(['name' => $n, 'slug' => strtolower($n), 'sort_order' => 1]), ['Food', 'Music']);
        $people = [];
        foreach ([[], ['instagram', 'tiktok'], ['tiktok']] as $platforms) {
            foreach ([null, ['pt'], ['lv', 'en']] as $languages) {
                foreach ([$food, $music] as $niche) {
                    $p = $this->makeInfluencer();
                    $p->socials()->delete();
                    foreach ($platforms as $platform) {
                        $p->socials()->create(['platform' => $platform, 'username' => $platform.$p->id]);
                    }
                    $p->niches()->create(['content_niche_id' => $niche->id]);
                    $p->forceFill(['languages' => $languages, 'status_rank' => $p->id % 4])->save();
                    $people[] = $p->fresh();
                }
            }
        }
        $service = app(EligibilityService::class);
        $reel = [['platform' => 'instagram', 'format' => 'reel', 'count' => 1]];
        $both = [...$reel, ['platform' => 'tiktok', 'format' => 'video', 'count' => 2]];
        $any = [['platform' => null, 'format' => 'short_video', 'count' => 1]];
        foreach ([[null, [], [], $any], ['insider', [$food], [], $any], [null, [$food, $music], ['pt'], $reel], ['club', [], ['lv'], $both], [null, [$music], ['pt', 'en'], $both], [null, [], [], null]] as [$status, $niches, $languages, $content]) {
            $offer = $this->makeOffer($this->brand, ['min_status' => $status, 'languages' => $languages ?: null]);
            foreach ($niches as $niche) {
                $offer->niches()->create(['content_niche_id' => $niche->id]);
            }
            if ($content !== null) {
                $offer->setContent($content);
                $offer->save();
            } else {
                // From before 0.20.0: one of the platforms it names is enough.
                $offer->platforms()->createMany([['platform' => 'instagram'], ['platform' => 'tiktok']]);
            }
            $offer = $offer->fresh(['niches', 'platforms']);
            $one = collect([...$people, $this->creator])->filter(fn (InfluencerProfile $p) => $service->isEligible($offer, $service->inputsFor($p->fresh())))->pluck('id')->sort()->values()->all();
            $this->assertSame($one, \App\Domain\Collaboration\Reach::of($offer)->creators()->pluck('id')->sort()->values()->all());
        }
    }

    public function test_pausing_waits_for_open_bookings_and_ends_undecided_requests(): void
    {
        $booked = $this->booked();
        Sanctum::actingAs($this->creator->user);
        $this->getJson('/api/v1/account/open-bookings')->assertOk()->assertJsonPath('data.0.code', $booked->code);
        $this->postJson('/api/v1/account/pause')->assertStatus(409)->assertJsonPath('error.code', 'open_bookings');
        $this->assertNull($this->creator->user->fresh()->paused_at);

        $this->machine->cancel($booked, $this->creator->user);
        $asked = $this->machine->request($this->creator, $this->offer->fresh(), $this->slot());
        $this->postJson('/api/v1/account/pause')->assertOk();
        $this->assertSame(Status::Cancelled, $asked->refresh()->status);
        $this->assertNotNull($this->creator->user->fresh()->paused_at);
    }

    public function test_a_brand_gets_creators_suggested_who_fit_the_invitation(): void
    {
        $niche = ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
        $this->offer->niches()->create(['content_niche_id' => $niche->id]);
        $this->offer->forceFill(['min_status' => 'insider', 'languages' => ['pt']])->save();
        $fits = $this->makeInfluencer(20_000);
        $top = $this->makeInfluencer(12_000);
        $top->forceFill(['status_override' => 'club'])->save();
        $fits->forceFill(['status_override' => 'insider'])->save();
        // One without the status, one who makes content in another language.
        $small = $this->makeInfluencer(2_000);
        $other = $this->makeInfluencer();
        $other->forceFill(['status_override' => 'club', 'languages' => ['lv']])->save();
        $asked = $this->makeInfluencer(90_000);
        foreach ([$fits, $top, $small, $other, $asked] as $p) {
            Reputation::forCreator($p->fresh());
            $p->niches()->create(['content_niche_id' => $niche->id]);
        }
        $this->machine->invite($this->brand->user, $asked, $this->offer->fresh(), $this->slot());

        Sanctum::actingAs($this->brand->user);
        $url = '/api/v1/house/invitations/'.$this->offer->code.'/suggestions';
        $this->assertSame([$top->user->username, $fits->user->username], $this->getJson($url)->assertOk()->json('data.*.username'));
        Sanctum::actingAs($this->makeBrand()->user);
        $this->getJson($url)->assertStatus(404);
    }
}
