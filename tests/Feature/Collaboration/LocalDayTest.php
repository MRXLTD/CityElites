<?php

namespace Tests\Feature\Collaboration;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use App\Models\BrandLocation;
use App\Support\Timezones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** "Today" is the day where the visit takes place. */
class LocalDayTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function bookingIn(float $lat, float $lng, string $cc, array $slot): Collaboration
    {
        $brand = $this->makeBrand();
        BrandLocation::query()->where('brand_profile_id', $brand->id)->sole()->update(['latitude' => $lat, 'longitude' => $lng, 'country_code' => $cc]);
        $offer = $this->makeOffer($brand);
        $slot = OfferSlot::query()->create($slot + ['offer_id' => $offer->id, 'capacity' => 1, 'party_size_max' => 1]);
        $machine = app(CollaborationMachine::class);

        return $machine->accept($machine->request($this->makeInfluencer(), $offer, $slot), $brand->user);
    }

    public function test_a_place_gets_its_zone_from_its_coordinates(): void
    {
        $this->assertSame('Europe/Riga', Timezones::near(56.95, 24.1, 'LV'));
        $this->assertSame('Atlantic/Madeira', Timezones::near(32.65, -16.9, 'PT'));
        $this->assertSame('America/Los_Angeles', Timezones::near(34.05, -118.24, 'us'));
        $this->assertSame('Europe/Riga', Timezones::near(56.95, 24.1));
        $this->assertSame('Europe/London', $this->makeBrand()->locations()->first()->timezone);
    }

    public function test_a_late_evening_visit_in_los_angeles_checks_in_on_its_own_day(): void
    {
        // 20:00 on 4 December in Los Angeles is already the 5th in UTC.
        $this->travelTo(Carbon::parse('2026-12-01 12:00', 'UTC'));
        $c = $this->bookingIn(34.05, -118.24, 'US', ['starts_at' => Carbon::parse('2026-12-04 20:00', 'America/Los_Angeles')->utc()]);

        $this->travelTo(Carbon::parse('2026-12-04 18:30', 'America/Los_Angeles')->utc());
        $this->assertTrue($c->fresh()->isVisitDay());
        $this->assertContains('pass', $c->fresh()->availableActionsFor($c->influencer->user));
        $this->assertSame([$c->id], Collaboration::query()->visitOn()->pluck('id')->all());

        app(CollaborationMachine::class)->checkInByCard($c, $c->brand->user, $c->influencer->user->code);
        $this->assertSame(Status::CheckedIn, $c->refresh()->status);
    }

    public function test_an_early_visit_in_riga_is_not_todays_the_evening_before(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00', 'UTC'));
        // 01:00 on the 5th in Riga is 23:00 UTC on the 4th.
        $c = $this->bookingIn(56.95, 24.1, 'LV', ['starts_at' => Carbon::parse('2026-12-05 01:00', 'Europe/Riga')->utc()]);
        $this->travelTo(Carbon::parse('2026-12-04 10:00', 'UTC'));
        $this->assertFalse($c->fresh()->isVisitDay());
        $this->assertTrue($c->fresh()->isVisitDay(1));
        $this->artisan('collaborations:send-reminders');
        $this->assertSame(2, AppNotification::query()->where('type', 'v2_reminder')->count());
    }

    public function test_an_any_time_day_lasts_until_the_places_own_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00', 'UTC'));
        $c = $this->bookingIn(34.05, -118.24, 'US', ['starts_at' => Carbon::parse('2026-12-04 23:59', 'UTC'), 'any_time' => true]);
        $late = Carbon::parse('2026-12-04 23:30', 'America/Los_Angeles')->utc();
        $this->travelTo($late);
        $this->assertTrue($c->fresh()->isVisitDay());
        app(CollaborationMachine::class)->sweep();
        $this->assertNull($c->fresh()->arrival_asked_at, 'Nobody is asked while the day still runs.');
        $this->assertNotContains('arrived', $c->fresh()->availableActionsFor($c->brand->user));
        // Once it is over the brand can say so, before anybody asks; the creator has to wait for its answer.
        $this->travelTo(Carbon::parse('2026-12-05 00:30', 'America/Los_Angeles')->utc());
        $this->assertSame('arrival', $c->fresh()->stageFor('influencer'));
        $this->assertContains('arrived', $c->fresh()->availableActionsFor($c->brand->user));
        $this->assertSame([], array_intersect(['arrived', 'cancel', 'pass'], $c->fresh()->availableActionsFor($c->influencer->user)));
        $this->travelTo(Carbon::parse('2026-12-05 15:00', 'UTC'));
        app(CollaborationMachine::class)->sweep();
        $this->assertNotNull($c->fresh()->arrival_asked_at);
        $this->assertSame(Status::Confirmed, $c->fresh()->status);
    }
}
