<?php

namespace Tests\Feature\Social;

use App\Domain\Social\BrightDataFetcher;
use App\Domain\Social\FetchFailed;
use App\Domain\Social\FollowerSources;
use App\Domain\Social\FollowerSync;
use App\Domain\Social\InstagramScraper;
use App\Domain\Social\PageClient;
use App\Models\SocialLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Instagram and X counts bought from Bright Data's Web Scraper API (all requests faked). */
class BrightDataTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const API = 'https://brightdata.test/datasets/v3';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'socials.enabled' => true, 'socials.fake' => false, 'socials.delay_ms' => 0, 'cache.default' => 'array',
            'socials.proxy.url' => null, 'socials.proxy.webshare.username' => null, 'socials.proxy.platforms' => ['instagram', 'x'],
            'socials.brightdata' => [
                'api_key' => 'secret-key', 'platforms' => ['instagram', 'x'],
                'datasets' => ['instagram' => 'gd_ig', 'x' => 'gd_x'],
                'base_url' => self::API, 'fresh_hours' => 168, 'timeout' => 5, 'wait_seconds' => 60,
            ],
        ]);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function fetch(string $platform, string $handle): int|string
    {
        try {
            return app(FollowerSources::class)->for($platform)->read($handle)->count();
        } catch (FetchFailed $e) {
            return $e->kind;
        }
    }

    public function test_a_key_switches_instagram_and_x_to_bright_data_and_off_the_proxy(): void
    {
        $sources = app(FollowerSources::class);
        $this->assertInstanceOf(BrightDataFetcher::class, $sources->for('instagram'));
        $this->assertInstanceOf(BrightDataFetcher::class, $sources->for('x'));
        $this->assertSame('Bright Data', $sources->sourceName('x'));

        config(['socials.proxy.url' => 'http://u:p@proxy.test:7000']);
        $this->assertFalse(PageClient::usesProxy('instagram'), 'Bright Data wins over the proxy');

        config(['socials.brightdata.platforms' => ['x']]);
        $this->assertInstanceOf(InstagramScraper::class, $sources->for('instagram'));

        config(['socials.proxy.url' => null, 'socials.brightdata.api_key' => '']);
        $this->assertNull($sources->for('x'));
    }

    public function test_it_asks_for_the_profile_url_and_reads_followers(): void
    {
        Http::fake([
            self::API.'/scrape*' => fn (Request $r) => Http::response(str_contains($r->url(), 'gd_ig')
                ? [['account' => 'natgeo', 'followers' => 283000000, 'url' => 'https://www.instagram.com/natgeo']]
                : [['id' => 'NASA', 'followers' => 89400000]]),
        ]);

        $this->assertSame(283000000, $this->fetch('instagram', 'natgeo'));
        $this->assertSame(89400000, $this->fetch('x', 'nasa'));

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::API.'/scrape?dataset_id=gd_ig&format=json&include_errors=true')
            && $r->hasHeader('Authorization', 'Bearer secret-key')
            && $r['input'] === [['url' => 'https://www.instagram.com/natgeo/']]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'dataset_id=gd_x') && $r['input'] === [['url' => 'https://x.com/nasa']]);
    }

    public function test_answers_it_cannot_trust_or_use(): void
    {
        $answers = [
            'other' => Http::response([['account' => 'someoneelse', 'followers' => 5]]),
            'gone' => Http::response([['error' => 'Page does not exist', 'error_code' => 'dead_page']]),
            'shy' => Http::response([['account' => 'shy', 'is_private' => true, 'warning' => 'Profile is private']]),
            'odd' => Http::response([['error' => 'Crawl failed', 'error_code' => 'crawl_failed']]),
            'empty' => Http::response([]),
            'down' => Http::response('', 502),
            'badkey' => Http::response(['error' => 'Invalid credentials'], 401),
            'busy' => Http::response('', 429),
        ];
        Http::fake(fn (Request $r) => $answers[basename(rtrim($r['input'][0]['url'], '/'))]);

        $this->assertSame(FetchFailed::UNAVAILABLE, $this->fetch('instagram', 'other'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('instagram', 'gone'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('instagram', 'shy'));
        $this->assertSame(FetchFailed::UNAVAILABLE, $this->fetch('instagram', 'odd'));
        $this->assertSame(FetchFailed::UNAVAILABLE, $this->fetch('instagram', 'empty'));
        $this->assertSame(FetchFailed::UNAVAILABLE, $this->fetch('instagram', 'down'));
        $this->assertSame(FetchFailed::BLOCKED, $this->fetch('instagram', 'badkey'));
        $this->assertSame(FetchFailed::BLOCKED, $this->fetch('instagram', 'busy'));
    }

    public function test_a_slow_collection_is_polled_then_downloaded(): void
    {
        Http::fake([
            self::API.'/scrape*' => Http::response(['snapshot_id' => 's_1', 'message' => 'still running'], 202, ['Retry-After' => '10']),
            self::API.'/progress/s_1' => Http::sequence()->push(['status' => 'running'])->push(['status' => 'ready']),
            self::API.'/snapshot/s_1*' => Http::response([['id' => 'nasa', 'followers' => 1234]]),
        ]);

        $this->assertSame(1234, $this->fetch('x', 'nasa'));
        Sleep::assertSleptTimes(2);
    }

    public function test_a_collection_that_takes_too_long_is_retried_later(): void
    {
        config(['socials.brightdata.wait_seconds' => 0]);
        Http::fake([self::API.'/scrape*' => Http::response(['snapshot_id' => 's_2'], 202)]);

        $this->assertSame(FetchFailed::UNAVAILABLE, $this->fetch('x', 'nasa'));
    }

    public function test_paid_counts_are_reused_for_their_own_freshness(): void
    {
        $this->makeInfluencer()->socials()->where('platform', 'instagram')->update(['username' => 'natgeo', 'following_count' => 0]);
        SocialLookup::forceCreate(['platform' => 'instagram', 'handle' => 'natgeo', 'followers' => 5, 'status' => 'ok', 'checked_at' => now()->subDays(2)]);
        Http::fake([self::API.'/scrape*' => Http::response([['account' => 'natgeo', 'followers' => 283000000]])]);

        // Two days old: past the scrapers' 20 hours, within Bright Data's week.
        app(FollowerSync::class)->run();
        Http::assertNothingSent();

        $this->travel(6)->days();
        $result = app(FollowerSync::class)->run();
        $this->assertSame(1, $result['updated']);
        $this->assertDatabaseHas('influencer_social_accounts', ['platform' => 'instagram', 'username' => 'natgeo', 'following_count' => 283000000]);
    }

    public function test_saving_the_socials_recounts_every_handle_at_once(): void
    {
        $profile = $this->makeInfluencer();
        $profile->socials()->where('platform', 'instagram')->update(['username' => 'natgeo', 'following_count' => 5]);
        // A paid count from yesterday: the nightly run would keep it for a week, a save does not.
        SocialLookup::forceCreate(['platform' => 'instagram', 'handle' => 'natgeo', 'followers' => 5, 'status' => 'ok', 'checked_at' => now()->subDay()]);
        Http::fake([self::API.'/scrape*' => Http::response([['account' => 'natgeo', 'followers' => 283000000]])]);

        $this->withoutDefer();
        \Laravel\Sanctum\Sanctum::actingAs($profile->user);
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => 'natgeo']]])->assertOk();

        Http::assertSentCount(1);
        $this->assertDatabaseHas('influencer_social_accounts', ['influencer_profile_id' => $profile->id, 'platform' => 'instagram', 'following_count' => 283000000]);
    }
}
