<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** collaborations:send-reminders: the day before (both sides) and on the day (creator), once each. */
class BookingRemindersTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(9, 0));
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
    }

    private function booking(\DateTimeInterface $startsAt, ?InfluencerProfile $creator = null): Collaboration
    {
        $slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => $startsAt, 'capacity' => 5, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);

        return $machine->accept($machine->request($creator ?? $this->makeInfluencer(), $this->offer, $slot), $this->brand->user);
    }

    private function reminders(int $userId): Collection
    {
        return AppNotification::query()->where('user_id', $userId)->whereIn('type', ['v2_reminder', 'v2_today'])->get();
    }

    public function test_both_sides_hear_the_day_before_and_the_creator_on_the_day_once(): void
    {
        $tomorrow = $this->booking(now()->addDay()->setTime(19, 30));
        $today = $this->booking(now()->setTime(20, 0));
        $later = $this->booking(now()->addDays(3)->setTime(19, 0));

        $this->artisan('collaborations:send-reminders')->expectsOutputToContain('Sent 1 day-before reminder(s) and 1 day-of notification(s).')->assertSuccessful();

        $creatorTomorrow = $this->reminders($tomorrow->influencer->user_id);
        $this->assertCount(1, $creatorTomorrow);
        $this->assertSame("/bookings/{$tomorrow->code}", $creatorTomorrow->first()->url);
        $this->assertStringContainsString('Visit tomorrow', $creatorTomorrow->first()->body);

        $brand = $this->reminders($this->brand->user_id);
        $this->assertCount(1, $brand, 'the brand gets the day-before reminder only');
        $this->assertSame("/requests/{$tomorrow->code}", $brand->first()->url);

        $creatorToday = $this->reminders($today->influencer->user_id);
        $this->assertCount(1, $creatorToday);
        $this->assertStringContainsString('today', $creatorToday->first()->body);
        $this->assertCount(0, $this->reminders($later->influencer->user_id));

        // A second run the same day sends nothing new.
        $this->artisan('collaborations:send-reminders')->expectsOutputToContain('Sent 0 day-before reminder(s) and 0 day-of notification(s).');

        // Next morning the tomorrow booking gets its day-of nudge.
        $this->travel(1)->days();
        $this->artisan('collaborations:send-reminders')->expectsOutputToContain('Sent 0 day-before reminder(s) and 1 day-of notification(s).');
        $this->assertCount(2, $this->reminders($tomorrow->influencer->user_id));
    }

    public function test_only_confirmed_bookings_and_a_new_date_resets_them(): void
    {
        $slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDay()->setTime(18, 0), 'capacity' => 5, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);
        $pending = $machine->request($this->makeInfluencer(), $this->offer, $slot);
        $cancelled = $this->booking(now()->addDay()->setTime(19, 0));
        $machine->cancel($cancelled, $this->brand->user);

        $this->artisan('collaborations:send-reminders')->expectsOutputToContain('Sent 0 day-before');
        $this->assertCount(0, $this->reminders($pending->influencer->user_id));

        $moved = $this->booking(now()->addDay()->setTime(20, 0));
        $this->artisan('collaborations:send-reminders');
        $this->assertNotNull($moved->fresh()->reminder_sent_at);

        $other = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(4)->setTime(20, 0), 'capacity' => 5, 'party_size_max' => 2]);
        $machine->proposeReschedule($moved, $moved->influencer->user, $other->id);
        $machine->acceptReschedule($moved, $this->brand->user);
        $this->assertNull($moved->fresh()->reminder_sent_at, 'a new date gets its own reminders');

        $admin = $this->makeUser('admin');
        $this->travel(3)->days();
        $this->artisan('collaborations:send-reminders');
        $this->actingAs($admin)->get("/admin/collaborations/{$moved->code}")->assertOk()->assertSee('Day before:');
    }
}
