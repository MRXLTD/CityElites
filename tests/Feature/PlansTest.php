<?php

namespace Tests\Feature;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Feature;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\PlanSweep;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\Subscription;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Removal;
use App\Domain\Collaboration\Status;
use App\Domain\Membership\MembershipService;
use App\Domain\Team\Team;
use App\Domain\Team\TeamMember;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\OfferView;
use App\Mail\JoinCodeMail;
use App\Mail\PlanMail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Support\Options;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\Concerns\PaysWithStripe;
use Tests\TestCase;
use ZipArchive;

/** What brands pay for, what a plan includes, free months and bringing in others (user decision 2026-12-25). */
class PlansTest extends TestCase
{
    use BuildsMarketplace;
    use PaysWithStripe;
    use RefreshDatabase;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Mail::fake();
        $this->brand = $this->makeBrand();
        $this->brand->forceFill(['business_name' => 'Harbour Kitchen'])->save();
    }

    private function limit(string $slug, Feature $feature, ?int $limit, bool $on = true): void
    {
        $plan = $this->plan($slug);
        $plan->forceFill(['features' => [$feature->value => ['on' => $on, 'limit' => $limit]] + (array) $plan->features])->save();
    }

    private function offerWithDate(BrandProfile $brand, bool $instant = false): Offer
    {
        $offer = $this->makeOffer($brand);
        $offer->bookingSlots()->create(['starts_at' => now()->addDays(3)->setTime(18, 0), 'capacity' => 5, 'party_size_max' => 2, 'instant_book' => $instant]);
        $offer->platforms()->create(['platform' => 'instagram']);
        $offer->niches()->create(['content_niche_id' => $this->niche()->id]);

        return $offer;
    }

    private function niche(): ContentNiche
    {
        return ContentNiche::query()->first() ?? ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
    }

    /** Somebody the brand's invitations are for. */
    private function creator(): InfluencerProfile
    {
        $creator = $this->makeInfluencer();
        $creator->niches()->create(['content_niche_id' => $this->niche()->id]);

        return $creator;
    }

    public function test_the_price_list_is_public_and_says_that_every_plan_includes_everything(): void
    {
        $r = $this->getJson('/api/v1/plans')->assertOk()->assertJsonPath('same', true)->assertJsonPath('welcome', ['months' => 3, 'plan' => 'Pro'])->assertJsonPath('referral', null);
        $this->assertSame([['Free', 0], ['Plus', 6900], ['Pro', 9900]], array_map(fn (array $p) => [$p['name'], $p['price_cents']], $r->json('plans')));
        $this->assertCount(count(Feature::cases()), $r->json('plans.0.features'));

        // A limit shows in its own words, in every list at the same place.
        $this->limit('free', Feature::LiveInvitations, 1);
        $this->limit('free', Feature::Club, null, on: false);
        $free = $this->getJson('/api/v1/plans')->assertJsonPath('same', false)->json('plans.0.features');
        $this->assertSame(['key' => 'live_invitations', 'text' => '1 live invitation', 'included' => true], $free[0]);
        $this->assertFalse(collect($free)->firstWhere('key', 'club')['included']);

        // One that is taken back is no longer on the list.
        $this->plan('plus')->forceFill(['offered' => false])->save();
        $this->assertCount(2, $this->getJson('/api/v1/plans')->json('plans'));
    }

    public function test_a_new_brand_gets_three_months_from_the_day_it_is_let_in(): void
    {
        $user = app(MembershipService::class)->submitBrand(['email' => 'new@example.test', 'name' => 'Rui', 'business_name' => 'Casa Verde']);
        $this->assertSame('free', Plans::of($user->brandProfile)->source);

        $user->brandProfile->forceFill(['approved_at' => now()])->save();
        $now = Plans::of($user->brandProfile);
        $this->assertSame(['pro', 'welcome', now()->addMonthsNoOverflow(3)->toDateString()], [$now->plan->slug, $now->source, $now->until->toDateString()]);
        // Once: a second look by our team brings nothing more.
        $user->brandProfile->forceFill(['approved_at' => now()->addDay()])->save();
        $this->assertSame(1, PlanGrant::query()->where('brand_profile_id', $user->brandProfile->id)->count());

        // The admin can change it, and switch it off.
        Options::set('plans.welcome_months', 1);
        Options::set('plans.welcome_plan', $this->plan('plus')->id);
        $this->assertSame(['plus', now()->addMonthNoOverflow()->toDateString()], [Plans::of($b = $this->makeBrand())->plan->slug, Plans::of($b)->until->toDateString()]);
        Options::set('plans.welcome_months', 0);
        $this->assertSame('free', Plans::of($this->makeBrand())->source);
        $this->assertNull($this->getJson('/api/v1/plans')->json('welcome'));
    }

    public function test_after_the_free_months_a_brand_is_on_free_and_hears_it_before(): void
    {
        $this->travel(80)->days();
        $done = app(PlanSweep::class)->run();
        $this->assertSame([1, 0], [$done['warned'], $done['ended']]);
        Mail::assertSent(PlanMail::class, fn (PlanMail $m) => str_starts_with($m->heading, 'Your free time on Pro ends on ') && $m->hasTo($this->brand->user->email));
        $this->assertSame(0, app(PlanSweep::class)->run()['warned']);

        $this->travel(14)->days();
        $this->assertSame('free', Plans::of($this->brand)->source);
        $this->assertSame(1, app(PlanSweep::class)->run()['ended']);
        Mail::assertSent(PlanMail::class, fn (PlanMail $m) => $m->heading === 'Harbour Kitchen is on Free now');
        $this->assertSame(0, app(PlanSweep::class)->run()['ended']);
        $this->assertSame(['plan_ending', 'plan_ended'], AppNotification::query()->where('user_id', $this->brand->user_id)->orderBy('id')->pluck('type')->all());
    }

    // ---- what a plan leaves out --------------------------------------

    public function test_live_invitations_have_a_limit_and_those_that_are_live_stay(): void
    {
        $this->withoutFreeTime($this->brand);
        $live = $this->offerWithDate($this->brand);
        $second = $this->offerWithDate($this->brand);
        $this->limit('free', Feature::LiveInvitations, 1);

        $this->actingAs($this->brand->user)->getJson('/api/v1/house/options')->assertJsonPath('plan', ['name' => 'Free', 'full' => 'Free includes 1 live invitation at a time.', 'instant_book' => true, 'invites' => true, 'upgrades' => [['feature' => 'live_invitations', 'plan' => 'Plus', 'text' => 'For more invitations at the same time', 'photo' => url('gfx/images/site/hero-dining.webp')]]]);
        $this->postJson('/api/v1/house/invitations', ['title' => 'Sunday brunch', 'cover' => 'x', 'brief' => str_repeat('Two photos please. ', 3), 'rewards' => [['type' => 'experience', 'details' => str_repeat('Brunch for two. ', 3)]], 'slots' => [['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1]]])
            ->assertForbidden()->assertJsonPath('error.code', 'plan_limit')->assertJsonPath('error.context', ['feature' => 'live_invitations', 'limit' => 1, 'plan' => 'Free'])->assertJsonPath('error.message', 'Free includes 1 live invitation at a time.');
        // Both stay live. A paused one can't come back while the other is there.
        $this->assertSame(2, Plans::used($this->brand, Feature::LiveInvitations));
        $this->patchJson("/api/v1/house/invitations/{$second->code}", ['status' => 'inactive'])->assertOk();
        $this->patchJson("/api/v1/house/invitations/{$second->code}", ['status' => 'active'])->assertForbidden();
        $this->patchJson("/api/v1/house/invitations/{$live->code}", ['status' => 'inactive'])->assertOk();
        $this->patchJson("/api/v1/house/invitations/{$second->code}", ['status' => 'active'])->assertOk();

        // A new date for one that has ended brings it back.
        $live->bookingSlots()->update(['starts_at' => now()->subDay()]);
        $live->syncWindowFromSlots();
        $live->fresh()->forceFill(['status' => 'active'])->save();
        $this->postJson("/api/v1/house/invitations/{$live->code}/slots", ['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1])->assertForbidden();
    }

    public function test_bookings_and_invites_a_month_have_a_limit(): void
    {
        $this->withoutFreeTime($this->brand);
        $this->limit('free', Feature::Bookings, 1);
        $offer = $this->offerWithDate($this->brand, instant: true);
        $slot = $offer->bookingSlots()->first();
        [$mia, $leo, $eva] = [$this->creator(), $this->creator(), $this->creator()];
        $ask = fn ($who) => $this->actingAs($who->user)->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id]);

        // The first books at once; after that a date with Instant Book takes requests.
        $ask($mia)->assertCreated()->assertJsonPath('status', 'confirmed');
        $ask($leo)->assertCreated()->assertJsonPath('status', 'requested');
        $asked = Collaboration::query()->where('influencer_profile_id', $leo->id)->sole();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->brand->user)->postJson("/api/v1/collaborations/{$asked->code}/accept")->assertForbidden()->assertJsonPath('error.message', 'Free includes 1 booking a month, and you’ve reached that.');

        // Whom the brand invites is never refused; the brand can invite only so many.
        $this->limit('free', Feature::Invites, 1);
        $this->postJson("/api/v1/house/invitations/{$offer->code}/invite", ['username' => $eva->user->username, 'slot_id' => $slot->id])->assertCreated();
        $this->postJson("/api/v1/house/invitations/{$offer->code}/invite", ['username' => $this->makeInfluencer()->user->username, 'slot_id' => $slot->id])->assertForbidden();
        $invited = Collaboration::query()->where('influencer_profile_id', $eva->id)->sole();
        $this->app['auth']->forgetGuards();
        $this->actingAs($eva->user)->postJson("/api/v1/collaborations/{$invited->code}/accept")->assertOk()->assertJsonPath('status', 'confirmed');

        // The next month counts from nothing.
        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addHour());
        $this->assertSame([0, 0], [Plans::used($this->brand, Feature::Bookings), Plans::used($this->brand, Feature::Invites)]);
        // Confirmed bookings are what they were.
        $this->assertSame(2, Collaboration::query()->where('status', Status::Confirmed->value)->count());
    }

    public function test_what_a_plan_leaves_out_names_the_cheapest_plan_that_opens_it(): void
    {
        [$plus, $pro] = [Plan::where('slug', 'plus')->first(), Plan::where('slug', 'pro')->first()];
        $off = ['club' => ['on' => false, 'limit' => null]];
        Plan::where('slug', 'free')->first()->forceFill(['features' => $off + ['live_invitations' => ['on' => true, 'limit' => 1], 'team' => ['on' => true, 'limit' => 1]]])->save();
        $plus->forceFill(['features' => $off])->save();
        app()->forgetInstance(Plans::ALL);
        PlanGrant::query()->delete();
        $brand = $this->makeBrand();
        PlanGrant::query()->delete();
        $this->makeOffer($brand);

        $this->assertSame([
            ['feature' => 'live_invitations', 'plan' => $plus->name],
            ['feature' => 'team', 'plan' => $plus->name],
            ['feature' => 'club', 'plan' => $pro->name],
        ], array_map(fn (array $u) => ['feature' => $u['feature'], 'plan' => $u['plan']], Plans::upgrades($brand->fresh())));
        // The apps take the words and the photo from here: every feature has them (user decision 2026-12-31).
        foreach (Feature::cases() as $feature) {
            $this->assertNotSame('', $feature->opens());
            $this->assertFileExists(public_path((string) str($feature->photo())->after(url('').'/')));
        }

        Plans::grant($brand, $pro, 1, 'gift');
        $this->assertSame([], Plans::upgrades($brand->fresh()));
    }

    public function test_switches_locations_and_the_team(): void
    {
        $this->withoutFreeTime($this->brand);
        $offer = $this->offerWithDate($this->brand, instant: true);
        foreach ([Feature::InstantBook, Feature::Club, Feature::Suggestions] as $f) {
            $this->limit('free', $f, null, on: false);
        }
        $this->limit('free', Feature::Locations, 1);
        $this->limit('free', Feature::Team, 1);

        // Creators see and get an ordinary date.
        $mia = $this->creator();
        $this->actingAs($mia->user)->getJson("/api/v1/invitations/{$offer->code}")->assertJsonPath('slots.0.instant_book', false);
        $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $offer->bookingSlots()->first()->id])->assertJsonPath('status', 'requested');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->brand->user);
        $this->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1, 'instant_book' => true])->assertForbidden()->assertJsonPath('error.context.feature', 'instant_book');
        $this->postJson("/api/v1/house/invitations/{$offer->code}/slots", ['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1])->assertCreated();
        $this->getJson('/api/v1/house/club')->assertForbidden()->assertJsonPath('error.message', 'Free doesn’t include the Club.');
        $this->getJson("/api/v1/house/invitations/{$offer->code}/suggestions")->assertOk()->assertJsonPath('data', []);
        $this->postJson('/api/v1/house/locations', ['place_id' => 'x'])->assertForbidden()->assertJsonPath('error.message', 'Free includes 1 location.');
        $this->postJson('/api/v1/house/team/invites', ['email' => 'ana@example.test'])->assertForbidden()->assertJsonPath('error.message', 'Free doesn’t include a team.');

        // An invitation that is open counts; sending it again doesn't.
        $this->limit('free', Feature::Team, 2);
        $this->postJson('/api/v1/house/team/invites', ['email' => 'ana@example.test'])->assertOk();
        $this->postJson('/api/v1/house/team/invites', ['email' => 'ana@example.test'])->assertOk();
        $this->postJson('/api/v1/house/team/invites', ['email' => 'rui@example.test'])->assertForbidden()->assertJsonPath('error.message', 'Free includes a team of 2.');
        // Locations and the team are never counted out loud (user decision 2026-12-30); the rest is.
        $this->getJson('/api/v1/house/plan')->assertJsonPath('current.usage', []);
        $this->limit('free', Feature::LiveInvitations, 2);
        $this->getJson('/api/v1/house/plan')->assertJsonPath('current.usage.0.key', 'live_invitations')->assertJsonPath('current.usage.0.limit', 2);
    }

    /** The five parts of 31 December 2026. */
    public function test_numbers_advertisements_and_statuses_can_be_left_out(): void
    {
        $this->withoutFreeTime($this->brand);
        $ad = $this->offerWithDate($this->brand);
        $ad->forceFill(['collaboration_type' => 'advertisement', 'min_status' => 'club'])->save();
        $review = $this->offerWithDate($this->brand);
        $this->actingAs($this->brand->user);
        $this->getJson('/api/v1/house/desk')->assertJsonPath('numbers', true);
        foreach ([Feature::Numbers, Feature::Advertisements, Feature::ByStatus] as $f) {
            $this->limit('free', $f, null, on: false);
        }

        $this->getJson('/api/v1/house/desk')->assertOk()->assertJsonPath('numbers', false)->assertJsonPath('insights.approval_rate', null)->assertJsonPath('insights.completed', 0);

        // What is published stays; nothing new, and an advertisement that was closed can't be opened again.
        $new = ['title' => 'Tasting menu', 'description' => str_repeat('Lovely evening. ', 5), 'cover' => 'x', 'rewards' => [['type' => 'experience', 'details' => 'Dinner for two with wine pairing']], 'brief' => str_repeat('Show the food. ', 5), 'slots' => [['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1]]];
        $this->postJson('/api/v1/house/invitations', ['collaboration_type' => 'advertisement'] + $new)->assertForbidden()->assertJsonPath('error.context.feature', 'advertisements')->assertJsonPath('error.message', 'Free doesn’t include advertisements.');
        $this->postJson('/api/v1/house/invitations', ['collaboration_type' => 'review', 'min_status' => 'club'] + $new)->assertForbidden()->assertJsonPath('error.context.feature', 'by_status');
        $url = "/api/v1/house/invitations/{$ad->code}";
        $this->patchJson($url, ['title' => 'Another name', 'min_status' => 'club'])->assertOk()->assertJsonPath('min_status', 'club');
        $this->patchJson($url, ['min_status' => 'insider'])->assertForbidden()->assertJsonPath('error.context.feature', 'by_status');
        $this->patchJson("/api/v1/house/invitations/{$review->code}", ['min_status' => 'insider'])->assertForbidden();
        $this->patchJson($url, ['min_status' => null])->assertOk()->assertJsonPath('min_status', null);
        $this->postJson("{$url}/slots", ['starts_at' => now()->addWeek()->toIso8601String(), 'capacity' => 1])->assertCreated();
        $this->patchJson($url, ['status' => 'inactive'])->assertOk();
        $this->patchJson($url, ['status' => 'active'])->assertForbidden()->assertJsonPath('error.context.feature', 'advertisements');
        $this->patchJson("/api/v1/house/invitations/{$review->code}", ['status' => 'inactive'])->assertOk();
        $this->patchJson("/api/v1/house/invitations/{$review->code}", ['status' => 'active'])->assertOk();
    }

    public function test_the_results_of_an_invitation(): void
    {
        $this->withoutFreeTime($this->brand);
        $offer = $this->offerWithDate($this->brand);
        $slot = $offer->bookingSlots()->first();
        $has = fn (Status $status, array $more = []): Collaboration => Collaboration::query()->forceCreate($more + ['influencer_profile_id' => $this->withAudience(1000)->id, 'offer_id' => $offer->id, 'brand_profile_id' => $this->brand->id, 'offer_slot_id' => $slot->id, 'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1]);
        $has(Status::Completed);
        $has(Status::CheckedIn, ['initiated_by' => 'brand']);
        $has(Status::Delivered, ['walk_in' => true]);
        $has(Status::Declined);
        $has(Status::NoShow);
        OfferView::seen($offer->id, $this->creator()->user_id);

        $this->actingAs($this->brand->user);
        $this->getJson("/api/v1/house/invitations/{$offer->code}")->assertJsonPath('results', ['seen' => 1, 'requests' => 3, 'visits' => 3, 'audience' => 3000]);
        $this->limit('free', Feature::Results, null, on: false);
        $this->getJson("/api/v1/house/invitations/{$offer->code}")->assertOk()->assertJsonPath('results', null)->assertJsonPath('counts.requests', 0);
    }

    private function withAudience(int $count): InfluencerProfile
    {
        $creator = $this->creator();
        $creator->socials()->delete();
        $creator->socials()->forceCreate(['platform' => 'instagram', 'username' => 'c'.$creator->id, 'following_count' => $count]);

        return $creator;
    }

    public function test_all_content_in_one_place(): void
    {
        Storage::fake('local');
        $this->withoutFreeTime($this->brand);
        $offer = $this->offerWithDate($this->brand);
        $made = function (Status $status, BrandProfile $brand, Offer $offer, bool $sent = true): Collaboration {
            $c = Collaboration::query()->forceCreate(['influencer_profile_id' => $this->creator()->id, 'offer_id' => $offer->id, 'brand_profile_id' => $brand->id, 'offer_slot_id' => $offer->bookingSlots()->first()->id, 'status' => $status, 'initiated_by' => 'influencer', 'party_size' => 1, 'delivered_at' => now()]);
            Storage::disk('local')->put($path = DeliveryItem::folder($c->id).'/one.webp', 'picture');
            $c->deliveryItems()->create(['kind' => 'picture', 'path' => $path, 'sent_at' => $sent ? now() : null]);
            $c->deliveryItems()->create(['kind' => 'link', 'url' => "https://example.test/{$c->code}", 'sent_at' => $sent ? now() : null]);

            return $c;
        };
        $mine = $made(Status::Completed, $this->brand, $offer);
        $second = $made(Status::Delivered, $this->brand, $this->offerWithDate($this->brand));
        $made(Status::CheckedIn, $this->brand, $offer, sent: false);
        $blocked = $made(Status::Completed, $this->brand, $offer);
        DB::table('blocks')->insert(['user_id' => $blocked->influencer->user_id, 'blocked_user_id' => $this->brand->user_id, 'created_at' => now()]);
        $other = $this->makeBrand();
        $theirs = $made(Status::Completed, $other, $this->offerWithDate($other));

        $this->actingAs($this->brand->user);
        $this->getJson('/api/v1/house/content')->assertOk()->assertJsonCount(2, 'data')->assertJsonCount(2, 'invitations')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.booking', $second->code)->assertJsonPath('data.1.links', ["https://example.test/{$mine->code}"]);
        $picture = $this->getJson("/api/v1/house/content?invitation={$offer->code}")->assertJsonCount(1, 'data')->json('data.0.pictures.0.url');
        $this->get($picture)->assertOk();
        $this->getJson("/api/v1/house/content?invitation={$theirs->offer->code}")->assertJsonCount(0, 'data');

        $file = $this->get('/api/v1/house/content/download')->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $names = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $this->assertCount(3, $names);
        $this->assertStringContainsString($mine->code.'-1.webp', implode(' ', $names));
        $links = (string) $zip->getFromName('links.txt');
        $this->assertStringContainsString("https://example.test/{$second->code}", $links);
        $this->assertStringNotContainsString($theirs->code, $links.implode(' ', $names));
        $this->assertStringNotContainsString($blocked->code, $links.implode(' ', $names));

        $this->limit('free', Feature::Content, null, on: false);
        $this->getJson('/api/v1/house/content')->assertForbidden()->assertJsonPath('error.context.feature', 'content');
        $this->getJson('/api/v1/house/content/download')->assertForbidden();
        // In the booking itself it stays.
        $this->get($picture)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($mine->influencer->user)->getJson('/api/v1/house/content')->assertForbidden();
    }

    /** The plans on offer get the five new parts; one that leaves nothing out stays complete. */
    public function test_plans_that_leave_something_out_get_the_new_parts_too(): void
    {
        $this->limit('free', Feature::Club, null, on: false);
        $migration = require database_path('migrations/2027_01_22_100000_more_that_plans_leave_out.php');
        $migration->up();
        app()->forgetInstance(Plans::ALL);
        $left = fn (string $slug) => array_values(array_map(fn (Feature $f) => $f->value, array_filter(Feature::cases(), fn (Feature $f) => ! $this->plan($slug)->includes($f))));
        $this->assertSame(['club', 'numbers', 'advertisements', 'results', 'by_status', 'content'], $left('free'));
        $this->assertSame([], $left('plus'));
        $this->limit('plus', Feature::Team, 1);
        $migration->up();
        app()->forgetInstance(Plans::ALL);
        $this->assertSame(['by_status', 'content'], $left('plus'));
        $this->assertSame([], $left('pro'));
        $migration->down();
        app()->forgetInstance(Plans::ALL);
        $this->assertSame(['club'], $left('free'));
    }

    // ---- paying ------------------------------------------------------

    public function test_nobody_can_pay_before_stripe_is_connected(): void
    {
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertOk()->assertJsonPath('open', false)->assertJsonPath('plans.2.buyable', false)->assertJsonPath('subscription', null);
        $this->postJson('/api/v1/house/plan/checkout', ['plan' => 'pro'])->assertStatus(409)->assertJsonPath('error.code', 'payments_closed');
        $this->postJson('/api/v1/house/plan/details')->assertStatus(409)->assertJsonPath('error.code', 'no_subscription');
    }

    public function test_a_brand_subscribes_and_pays_after_its_free_months(): void
    {
        $this->connectStripe();
        $until = Plans::of($this->brand)->until;
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('open', true)->assertJsonPath('plans.2.buyable', true)->assertJsonPath('plans.0.buyable', false)->assertJsonPath('plans.2.first_charge_at', $until->toIso8601String());

        $url = $this->postJson('/api/v1/house/plan/checkout', ['plan' => 'pro'])->assertOk()->json('url');
        $this->assertStringContainsString('/settings/plan?paid=cs_test_', $url);
        $asked = collect($this->stripe->asked)->firstWhere(1, 'checkout/sessions')[2];
        $this->assertSame([$until->timestamp, true, 'required', false], [$asked['subscription_data']['trial_end'], $asked['tax_id_collection']['enabled'], $asked['billing_address_collection'], $asked['automatic_tax']['enabled']]);
        $this->assertSame($this->plan('pro')->stripe_price_id, $asked['line_items'][0]['price']);

        // Back on our page, before any event has come.
        $this->postJson('/api/v1/house/plan/refresh', ['session' => explode('paid=', $url)[1]])->assertOk()
            ->assertJsonPath('subscription.status', 'trialing')->assertJsonPath('subscription.renews_at', $until->toIso8601String())->assertJsonPath('subscription.card', 'Visa •••• 4242')->assertJsonPath('current.source', 'subscription');
        $this->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus'])->assertStatus(409)->assertJsonPath('error.code', 'already_subscribed');

        // Nobody is told that free time ends when the plan simply goes on.
        $this->travel(80)->days();
        $this->assertSame(0, app(PlanSweep::class)->run()['warned']);
    }

    public function test_free_time_that_ends_within_two_days_still_comes_first(): void
    {
        $this->freezeSecond();
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        PlanGrant::query()->create(['brand_profile_id' => $this->brand->id, 'plan_id' => $this->plan('pro')->id, 'reason' => 'gift', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addHours(5)]);
        $this->assertSame(now()->addHours(49)->timestamp, app(Billing::class)->firstCharge($this->brand, $this->plan('pro'))->timestamp);
        // Free time on a smaller plan doesn't put off a better one.
        PlanGrant::query()->update(['plan_id' => $this->plan('plus')->id, 'ends_at' => now()->addMonth()]);
        $this->assertNull(app(Billing::class)->firstCharge($this->brand, $this->plan('pro')));
        $this->assertNotNull(app(Billing::class)->firstCharge($this->brand, $this->plan('plus')));
    }

    public function test_the_iphone_app_opens_the_plans_already_logged_in(): void
    {
        $url = $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/website', ['drawer' => true])->assertOk()->json('url');
        $this->assertMatchesRegularExpression('#/login/link/\w{48}\?to=%2Fsettings%2Fplan&drawer=1$#', $url);
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        auth()->forgetGuards();

        $this->postJson('/api/v1/auth/login-link', ['token' => $token, 'device_name' => 'drawer'])->assertOk()->assertJsonPath('user.username', $this->brand->user->username);
        $this->postJson('/api/v1/auth/login-link', ['token' => $token, 'device_name' => 'drawer'])->assertStatus(422);
    }

    public function test_a_dearer_plan_is_confirmed_at_stripe_and_a_cheaper_one_waits_for_the_paid_month(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'plus');
        $this->actingAs($this->brand->user);

        $url = $this->postJson('/api/v1/house/plan/change', ['plan' => 'pro'])->assertOk()->json('url');
        $this->assertStringEndsWith('/settings/plan?changed=plan', $url);
        $flow = collect($this->stripe->asked)->firstWhere(1, 'billing_portal/sessions')[2];
        $this->assertSame(['subscription_update_confirm', Options::get('stripe.portal_change'), $this->plan('pro')->stripe_price_id], [$flow['flow_data']['type'], $flow['configuration'], $flow['flow_data']['subscription_update_confirm']['items'][0]['price']]);
        $renews = $this->postJson('/api/v1/house/plan/refresh')->assertJsonPath('current.slug', 'pro')->assertJsonPath('subscription.price_cents', 9900)->json('subscription.renews_at');

        // Down again: Pro until the month is over, Plus from then on, and nothing to pay now.
        $this->postJson('/api/v1/house/plan/change', ['plan' => 'plus'])->assertOk()->assertJsonPath('url', null);
        $this->getJson('/api/v1/house/plan')->assertJsonPath('current.slug', 'pro')->assertJsonPath('current.source', 'paid')->assertJsonPath('current.until', $renews)->assertJsonPath('subscription.slug', 'plus')->assertJsonPath('subscription.price_cents', 6900);
        // Up again within the same month: that is paid already.
        $this->postJson('/api/v1/house/plan/change', ['plan' => 'pro'])->assertOk()->assertJsonPath('url', null);
        $this->getJson('/api/v1/house/plan')->assertJsonPath('current.source', 'subscription')->assertJsonPath('subscription.slug', 'pro');
        $this->assertSame(0, PlanGrant::query()->where('reason', 'paid')->count());

        $this->postJson('/api/v1/house/plan/change', ['plan' => 'plus'])->assertOk();
        $this->travelTo(now()->addMonthNoOverflow()->addDay());
        $this->assertSame('plus', Plans::of($this->brand)->plan->slug);
    }

    public function test_ending_a_subscription_keeps_the_plan_until_the_paid_time_is_over(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'pro');
        $offer = $this->offerWithDate($this->brand);
        $this->actingAs($this->brand->user);

        $ends = $this->postJson('/api/v1/house/plan/cancel')->assertOk()->json('ends_at');
        $this->getJson('/api/v1/house/plan')->assertJsonPath('current.slug', 'pro')->assertJsonPath('current.until', $ends)->assertJsonPath('subscription.ends_at', $ends);
        $this->postJson('/api/v1/house/plan/resume')->assertOk();
        $this->getJson('/api/v1/house/plan')->assertJsonPath('subscription.ends_at', null)->assertJsonPath('current.until', null);

        // Over: Stripe says so, the brand is on Free and everything it had is still there.
        $this->postJson('/api/v1/house/plan/cancel')->assertOk();
        $has = Plans::subscription($this->brand);
        $this->stripe->happens($has->stripe_subscription_id, ['status' => 'canceled', 'ended_at' => now()->timestamp]);
        $this->stripeSays('customer.subscription.deleted', ['id' => $has->stripe_subscription_id, 'customer' => $has->stripe_customer_id]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('current.source', 'free')->assertJsonPath('subscription', null);
        $this->assertSame('active', $offer->fresh()->status);
        $this->assertSame('You’re on Free now', AppNotification::query()->where('type', 'plan_ended')->sole()->title);
        // And they can come back.
        $this->postJson('/api/v1/house/plan/checkout', ['plan' => 'plus'])->assertOk();
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_an_invoice_comes_by_email_and_stands_on_the_page(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'pro');
        $invoice = $this->invoice($this->brand);
        $this->stripeSays('invoice.paid', $invoice, 'evt_1');
        // The same event again, and the same invoice in another one: one email.
        $this->stripeSays('invoice.paid', $invoice, 'evt_1');
        $this->stripeSays('invoice.paid', $invoice, 'evt_2');

        Mail::assertSent(PlanMail::class, 1);
        Mail::assertSent(PlanMail::class, fn (PlanMail $m) => $m->heading === 'Your invoice CE-0001' && $m->hasTo('books@example.test') && $m->facts['Amount'] === '€99' && $m->action['url'] === 'https://invoice.stripe.test/i/1');
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('invoices.0.number', 'CE-0001')->assertJsonPath('invoices.0.total_cents', 9900);
        // The start of a free time is an invoice of nothing: not worth an email.
        $this->stripeSays('invoice.paid', $this->invoice($this->brand, 0));
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_a_failed_payment_is_told_and_only_after_two_weeks_the_plan_is_gone(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'pro');
        $has = Plans::subscription($this->brand);
        $this->stripe->happens($has->stripe_subscription_id, ['status' => 'past_due']);
        $this->stripeSays('invoice.payment_failed', $this->invoice($this->brand, status: 'open'));

        Mail::assertSent(PlanMail::class, fn (PlanMail $m) => $m->heading === 'A payment didn’t go through');
        $this->assertSame('plan_payment', AppNotification::query()->where('user_id', $this->brand->user_id)->latest('id')->value('type'));
        $this->assertSame('pro', Plans::of($this->brand)->plan->slug);
        $this->travel(13)->days();
        app(Billing::class)->sync($this->brand);
        $this->assertSame('pro', Plans::of($this->brand)->plan->slug);
        $this->travel(2)->days();
        $this->assertSame('free', Plans::of($this->brand)->plan->slug);
    }

    public function test_when_stripe_refuses_the_brand_hears_that_it_did_not_work(): void
    {
        $this->connectStripe();
        $this->stripe->refuse = new StripeException('Invalid API Key provided.', 401);
        $this->actingAs($this->brand->user)->postJson('/api/v1/house/plan/checkout', ['plan' => 'pro'])->assertStatus(502)->assertJsonPath('error.code', 'payment_provider')->assertDontSee('API Key');
    }

    public function test_every_person_of_the_team_can_change_the_plan_and_no_creator_can(): void
    {
        $this->connectStripe();
        $ana = $this->makeUser('team', ['username' => null]);
        TeamMember::query()->create(['brand_profile_id' => $this->brand->id, 'user_id' => $ana->id]);
        $this->actingAs($ana)->postJson('/api/v1/house/plan/checkout', ['plan' => 'pro'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeInfluencer()->user)->getJson('/api/v1/house/plan')->assertForbidden();
        // Somebody else's payment says nothing about ours.
        $other = $this->makeBrand();
        $this->app['auth']->forgetGuards();
        $session = collect($this->stripe->asked)->last(fn (array $a) => $a[1] === 'checkout/sessions');
        $this->assertNotNull($session);
        $this->actingAs($other->user)->postJson('/api/v1/house/plan/refresh', ['session' => 'cs_test_unknown'])->assertStatus(502);
        $this->assertNull(Plans::subscription($other));
    }

    // ---- going away --------------------------------------------------

    public function test_a_brand_that_pauses_stops_paying_and_one_that_goes_is_ended_at_once(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'pro');
        $this->actingAs($this->brand->user)->postJson('/api/v1/account/pause')->assertOk();
        $this->assertTrue(Plans::subscription($this->brand)->isEnding());

        $id = Plans::subscription($this->brand)->stripe_subscription_id;
        app(Removal::class)->user($this->brand->user->fresh(), how: 'member');
        $this->assertSame('canceled', $this->stripe->get("subscriptions/{$id}")['status']);
        $this->assertSame([0, 0], [Subscription::query()->count(), BrandProfile::query()->whereKey($this->brand->id)->count()]);
    }

    public function test_a_brand_whose_subscription_cannot_be_ended_is_not_removed(): void
    {
        $this->connectStripe();
        $this->withoutFreeTime($this->brand);
        $this->subscribe($this->brand, 'pro');
        $this->stripe->refuse = new StripeException('Down.', 503);
        $this->actingAs($this->brand->user)->postJson('/api/v1/account/delete', ['password' => 'password'])->assertStatus(502);
        $this->assertNotNull($this->brand->fresh());
    }

    // ---- bringing in others ------------------------------------------

    public function test_who_brings_in_a_business_gets_a_month_once_that_one_has_paid(): void
    {
        $this->connectStripe();
        $link = $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->json('referral.url');
        $code = explode('from=', $link)[1];
        $this->assertSame($this->brand->user->code, $code);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/plans?from={$code}")->assertJsonPath('referral.name', 'Harbour Kitchen')->assertJsonPath('referral.months', 1);
        $this->getJson('/api/v1/plans?from=BZZZZ')->assertJsonPath('referral', null);

        $new = app(MembershipService::class)->submitBrand(['email' => 'rui@example.test', 'name' => 'Rui', 'business_name' => 'Casa Verde'], null, $this->brand)->brandProfile;
        $new->forceFill(['approved_at' => now()])->save();
        [$ours, $theirs] = [Plans::of($this->brand)->until, Plans::of($new)->until];

        // Subscribed in the free months: nothing yet. The first payment counts.
        $this->subscribe($new, 'plus');
        $this->stripeSays('invoice.paid', $this->invoice($new, 0));
        $this->assertNull($new->fresh()->referral_rewarded_at);
        $this->travelTo($theirs->copy()->addMinute());
        $this->stripe->happens(Plans::subscription($new)->stripe_subscription_id, ['status' => 'active', 'trial_end' => null, 'items' => ['data' => [['id' => 'si_1', 'price' => $this->stripe->get('prices/'.$this->plan('plus')->stripe_price_id), 'current_period_end' => $next = now()->addMonthNoOverflow()->timestamp]]]]);
        $this->stripeSays('invoice.paid', $this->invoice($new, 6900));
        $this->stripeSays('invoice.paid', $this->invoice($new, 6900));

        // The new one pays a month later than it would have.
        $this->assertSame(Plans::subscription($new)->renews_at->timestamp, Carbon::createFromTimestamp($next)->addMonthNoOverflow()->timestamp);
        // Ours pays nothing: a month of Pro, starting now because the free months are over too.
        $this->assertTrue($ours->isPast());
        $this->assertSame(['pro', 'referral', now()->addMonthNoOverflow()->toDateString()], [Plans::of($this->brand)->plan->slug, Plans::of($this->brand)->source, Plans::of($this->brand)->until->toDateString()]);
        $this->assertSame(2, AppNotification::query()->where('type', 'plan_gift')->count());
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->brand->user)->getJson('/api/v1/house/plan')->assertJsonPath('referral.brought', 1)->assertJsonPath('referral.rewarded', 1);
    }

    public function test_the_link_is_remembered_while_the_address_is_confirmed(): void
    {
        $sent = null;
        $this->postJson('/api/v1/join/brand', ['city_id' => \App\Models\Location::forceCreate(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'population' => 1, 'latitude' => 57, 'longitude' => 24, 'provider' => 'test', 'external_id' => 'riga'])->id, 'business_name' => 'Casa Verde', 'name' => 'Rui', 'email' => 'rui@example.test', 'socials' => [['platform' => 'instagram', 'username' => 'casaverde']], 'from' => strtolower($this->brand->user->code)])->assertStatus(202);
        Mail::assertSent(JoinCodeMail::class, function ($m) use (&$sent) {
            $sent = $m->code;

            return true;
        });
        $this->postJson('/api/v1/join/verify', ['email' => 'rui@example.test', 'code' => $sent, 'device_name' => 'test'])->assertOk();
        $this->assertSame($this->brand->id, BrandProfile::query()->where('business_name', 'Casa Verde')->sole()->referred_by_id);
    }

    public function test_brands_of_the_same_people_bring_nothing(): void
    {
        config(['membership.several_brands' => true]);
        $this->connectStripe();
        $second = app(Team::class)->open($this->brand->user, 'Rooftop 22');
        $second->forceFill(['approved_at' => now(), 'referred_by_id' => $this->brand->id])->save();
        $this->withoutFreeTime($second);
        $this->subscribe($second, 'plus');
        $this->stripeSays('invoice.paid', $this->invoice($second, 6900));
        $this->assertSame(0, PlanGrant::query()->where('reason', 'referral')->count());
    }
}
