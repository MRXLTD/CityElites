<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Stats\Statistics;
use App\Models\InfluencerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Our own statistics (user decision 2026-12-25): counted here, without cookies and without naming anybody. */
class StatisticsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private const PHONE = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 19_0 like Mac OS X) AppleWebKit/605.1.15 Version/19.0 Mobile/15E148 Safari/604.1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->travelTo('2027-03-15 12:00:00');
    }

    /** @return array<string, int> */
    private function visits(): array
    {
        return DB::table('site_days')->pluck('count', 'kind')->map(fn ($n) => (int) $n)->all();
    }

    public function test_visits_to_the_website_are_counted_by_where_they_begin(): void
    {
        $mia = $this->makeInfluencer();
        foreach (['/', '/', '/join', '/download', '/'.$mia->user->username, '/discover/EABCD', '/login'] as $path) {
            $this->get($path, self::PHONE)->assertOk();
        }
        $this->assertEqualsCanonicalizing(['home' => 2, 'join' => 1, 'site' => 1, 'profiles' => 1, 'invitations' => 1, 'app' => 1], $this->visits());

        // Not again for the next page, nor for robots, nor for somebody who isn't there.
        $this->get('/', self::PHONE + ['Referer' => url('/join')])->assertOk();
        $this->get('/', ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk();
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
        $this->get('/', self::PHONE + ['Sec-Purpose' => 'prefetch;prerender'])->assertOk();
        $this->get('/nobody-with-that-name', self::PHONE)->assertNotFound();
        $this->assertSame(2, $this->visits()['home']);
        // A member at home is no visitor.
        $this->actingAs($mia->user)->get('/', self::PHONE)->assertOk();
        $this->assertSame(2, $this->visits()['home']);
        $this->assertSame(['day', 'kind', 'count'], array_values(array_intersect(['day', 'kind', 'count'], DB::getSchemaBuilder()->getColumnListing('site_days'))));
    }

    public function test_a_member_counts_once_a_day_when_the_app_is_opened(): void
    {
        $mia = $this->makeInfluencer();
        Sanctum::actingAs($mia->user);
        $this->getJson('/api/v1/me')->assertOk();
        $this->getJson('/api/v1/session')->assertOk();
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertSame(1, DB::table('member_days')->count());
        $this->travel(1)->days();
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertSame(['2027-03-15', '2027-03-16'], DB::table('member_days')->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser('admin'))->getJson('/api/v1/session');
        $this->assertSame(2, DB::table('member_days')->count());
    }

    private function booking(InfluencerProfile $creator, string $made, ?string $confirmed = null, ?string $visited = null): Collaboration
    {
        static $offer = null;
        $offer = $offer && $offer->exists && DB::table('offers')->where('id', $offer->id)->exists() ? $offer : $this->makeOffer($this->makeBrand());
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => $visited ?? '2027-04-01 19:00', 'capacity' => 9, 'party_size_max' => 2]);
        $c = Collaboration::query()->create(['offer_id' => $offer->id, 'offer_slot_id' => $slot->id, 'influencer_profile_id' => $creator->id, 'brand_profile_id' => $offer->campaign->brand_profile_id, 'brand_location_id' => $offer->campaign->brandProfile->locations()->first()->id, 'status' => $visited ? 'completed' : ($confirmed ? 'confirmed' : 'requested'), 'initiated_by' => 'influencer', 'party_size' => 1]);
        $c->forceFill(['created_at' => $made, 'confirmed_at' => $confirmed, 'checked_in_at' => $visited])->save();

        return $c;
    }

    private function applied(string $type, string $day, ?int $userId = null, string $status = 'approved'): void
    {
        DB::table('membership_requests')->insert(['type' => $type, 'name' => 'Somebody', 'email' => uniqid().'@example.test', 'status' => $status, 'details' => '{}', 'user_id' => $userId, 'created_at' => $day, 'updated_at' => $day]);
    }

    public function test_the_figures_compare_with_the_time_before(): void
    {
        $mia = $this->makeInfluencer();
        $leo = $this->makeInfluencer();
        $this->booking($mia, '2027-03-01 10:00', '2027-03-02 10:00', '2027-03-10 19:00');
        $this->booking($mia, '2027-03-11 10:00', '2027-03-12 10:00');
        $this->booking($leo, '2027-03-14 10:00');
        $this->booking($leo, '2027-02-01 10:00', '2027-02-02 10:00', '2027-02-05 19:00');
        $this->applied('creator', '2027-03-01 09:00', $mia->user_id);
        $this->applied('creator', '2027-03-03 09:00', $leo->user_id);
        $this->applied('creator', '2027-03-04 09:00', status: 'pending');
        $this->applied('brand', '2027-01-20 09:00');
        foreach ([[$mia, '2027-02-01'], [$leo, '2027-02-02'], [$mia, '2027-03-14'], [$mia, '2027-03-15']] as [$who, $day]) {
            DB::table('member_days')->insert(['user_id' => $who->user_id, 'day' => $day]);
        }
        DB::table('site_days')->insert([['day' => '2027-03-15', 'kind' => 'home', 'count' => 7], ['day' => '2027-03-14', 'kind' => 'profiles', 'count' => 2], ['day' => '2027-02-10', 'kind' => 'home', 'count' => 4]]);

        $stats = new Statistics(30);
        $figures = collect($stats->figures())->mapWithKeys(fn ($f) => [$f['key'] => [$f['now'], $f['before']]])->all();
        $this->assertSame(['site' => [9, 4], 'applied' => [3, 1], 'requests' => [3, 1], 'booked' => [2, 1], 'visits' => [1, 1], 'active' => [1, 2]], $figures);
        $this->assertSame(['before' => 2, 'again' => 1], $stats->returning());
        $this->assertSame([3, 2, 2, 2, 2, 2, 1], array_column($stats->path('creator'), 'count'));
        $this->assertSame([0, 0, 0, 0, 0, 0, 0], array_column($stats->path('brand'), 'count'));
        $this->assertSame(['label' => 'Home page', 'count' => 7], $stats->places()[0]);

        // Every column is one day, week or month, and they add up to the figure.
        foreach ([30 => 30, 90 => 13, 365 => 13] as $days => $columns) {
            $long = new Statistics($days);
            $series = $long->series();
            $this->assertCount($columns, $series['columns'], (string) $days);
            foreach ($long->figures() as $f) {
                $this->assertCount($columns, $series['rows'][$f['key']]);
                if ($f['key'] !== 'active') {
                    $this->assertSame($f['now'], array_sum($series['rows'][$f['key']]), $f['key'].' '.$days);
                }
            }
        }
    }

    public function test_the_page_is_there_for_every_role_and_for_nobody_else(): void
    {
        foreach (['owner', 'manager', 'support'] as $role) {
            $this->actingAs($this->makeUser('admin', ['admin_role' => $role]));
            foreach (['', '?days=90', '?days=365', '?days=nonsense'] as $query) {
                $this->get('/admin/statistics'.$query)->assertOk()->assertSee('Website visits')->assertSee('As a table');
            }
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeInfluencer()->user)->get('/admin/statistics')->assertNotFound();
    }
}
