<?php

namespace Tests\Feature\Notices;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Notices\NoticeKind;
use App\Mail\WeeklyInvitationsMail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** invitations:announce and invitations:weekly-email: new invitations reach the creators they suit. */
class InvitationAlertsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        // A Thursday, noon in London.
        $this->travelTo('2027-01-14 12:00:00');
        $this->brand = $this->makeBrand();
    }

    /** A creator at home in London, or that many degrees north of it. */
    private function creator(int $followers = 50000, float $north = 0): InfluencerProfile
    {
        $creator = $this->makeInfluencer($followers);
        $city = DB::table('locations')->insertGetId(['name' => 'City '.$creator->id, 'country' => 'United Kingdom', 'country_code' => 'GB', 'latitude' => 51.5 + $north, 'longitude' => -0.12]);
        $creator->locations()->forceCreate(['location_id' => $city, 'sort_order' => 0]);

        return $creator->fresh();
    }

    private function invitation(array $attributes = []): Offer
    {
        $offer = $this->makeOffer($this->brand, $attributes);
        $offer->platforms()->create(['platform' => 'instagram']);
        OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(6)->setTime(19, 0), 'capacity' => 5, 'party_size_max' => 2]);

        return $offer->fresh();
    }

    private function told(InfluencerProfile $creator): array
    {
        return AppNotification::query()->where('user_id', $creator->user_id)->where('type', 'new_invitation')->orderBy('id')->pluck('url')->all();
    }

    public function test_only_creators_nearby_who_meet_what_it_asks_for_are_told_once(): void
    {
        $near = $this->creator();
        $small = $this->creator(500);
        $small->forceFill(['languages' => ['lv']])->save();
        $far = $this->creator(50000, 3);
        $homeless = $this->makeInfluencer();
        $offer = $this->invitation(['languages' => ['pt']]);

        $this->artisan('invitations:announce')->assertSuccessful();
        $this->assertSame([], $this->told($near), 'the brand has ten minutes to correct it');

        $this->travel(11)->minutes();
        $this->artisan('invitations:announce');
        $this->artisan('invitations:announce');
        $this->assertSame(["/discover/{$offer->code}"], $this->told($near));
        foreach ([$small, $far, $homeless] as $other) {
            $this->assertSame([], $this->told($other));
        }
        $row = AppNotification::query()->where('user_id', $near->user_id)->sole();
        $this->assertSame($this->brand->business_name.' has a new invitation for you', $row->title);
        // No email of its own: the week's overview has it.
        Mail::assertNothingSent();
    }

    public function test_two_a_day_never_at_night_and_not_what_they_found_themselves(): void
    {
        $creator = $this->creator();
        $offers = collect([1, 2, 3])->map(fn () => $this->invitation());
        $this->travel(11)->minutes();
        $this->artisan('invitations:announce');
        $this->assertCount(2, $this->told($creator));

        // The third waits a day, but not into the night.
        $this->travelTo('2027-01-15 07:30:00');
        $this->artisan('invitations:announce');
        $this->assertCount(2, $this->told($creator));
        $this->travelTo('2027-01-15 12:30:00');
        $this->artisan('invitations:announce');
        $this->assertCount(3, $this->told($creator));
        $this->assertEqualsCanonicalizing($offers->map(fn (Offer $o) => "/discover/{$o->code}")->all(), $this->told($creator));

        $found = $this->invitation();
        app(CollaborationMachine::class)->request($creator, $found, $found->bookingSlots()->first());
        $this->travelTo('2027-01-16 14:00:00');
        $this->artisan('invitations:announce');
        $this->assertCount(3, $this->told($creator));

        // Too late: after three days it is no news, only part of the week's email.
        $late = $this->invitation();
        $this->travelTo('2027-01-16 23:30:00');
        $this->artisan('invitations:announce');
        $this->travelTo('2027-01-20 12:00:00');
        $this->artisan('invitations:announce');
        $this->assertNotContains("/discover/{$late->code}", $this->told($creator));
    }

    public function test_the_weekly_email_comes_on_thursday_at_ten_and_only_with_something_in_it(): void
    {
        $creator = $this->creator();
        $far = $this->creator(50000, 3);
        $off = $this->creator();
        NoticeKind::save($off->user, ['invitations' => ['email' => false]]);
        $offers = collect(range(1, 8))->map(fn () => $this->invitation());

        $this->travelTo('2027-01-14 13:00:00');
        $this->artisan('invitations:weekly-email')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2027-01-14 10:05:00');
        DB::table('offers')->update(['created_at' => now()->subDay()]);
        $this->artisan('invitations:weekly-email');
        $this->artisan('invitations:weekly-email');
        Mail::assertSent(WeeklyInvitationsMail::class, 1);
        Mail::assertSent(WeeklyInvitationsMail::class, function (WeeklyInvitationsMail $mail) use ($creator, $offers) {
            $html = $mail->render();
            $this->assertStringContainsString('/discover/'.$offers->last()->code, $html);
            $this->assertStringContainsString($this->brand->business_name, $html);
            $this->assertCount(6, $mail->invitations);

            return $mail->hasTo($creator->user->email) && $mail->total === 8 && $mail->hasSubject('8 new invitations for you this week');
        });

        // Next Thursday: nothing new, so nothing is sent.
        $this->travelTo('2027-01-21 10:05:00');
        $this->artisan('invitations:weekly-email');
        Mail::assertSent(WeeklyInvitationsMail::class, 1);
    }
}
