<?php

namespace Tests\Feature\Social;

use App\Domain\Social\Count;
use App\Domain\Social\FetchFailed;
use App\Domain\Social\FollowerSources;
use App\Domain\Social\FollowerSync;
use App\Domain\Social\PageClient;
use App\Models\InfluencerSocial;
use App\Models\SocialLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class FollowerCrawlerTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['socials.enabled' => true, 'socials.fake' => false, 'socials.delay_ms' => 0, 'socials.proxy.url' => null, 'socials.proxy.webshare.username' => null, 'socials.proxy.platforms' => ['instagram', 'x'], 'cache.default' => 'array']);
        Http::preventStrayRequests();
    }

    private function tiktokPage(string $handle, int $followers, int $status = 0): string
    {
        $data = ['__DEFAULT_SCOPE__' => ['webapp.user-detail' => $status
            ? ['statusCode' => $status]
            : ['statusCode' => 0, 'userInfo' => ['user' => ['uniqueId' => $handle], 'stats' => ['followerCount' => 1], 'statsV2' => ['followerCount' => (string) $followers]]]]];

        return '<html><script id="__UNIVERSAL_DATA_FOR_REHYDRATION__" type="application/json">'.json_encode($data).'</script></html>';
    }

    private function fetch(string $platform, string $handle): int|string
    {
        try {
            return app(FollowerSources::class)->for($platform)->read($handle)->count();
        } catch (FetchFailed $e) {
            return $e->kind;
        }
    }

    public function test_counts_are_parsed_from_page_text(): void
    {
        $this->assertSame(154673279, Count::parse('154,673,279'));
        $this->assertSame(46800000, Count::parse('46.8M'));
        $this->assertSame(1200, Count::parse('1.2K'));
        $this->assertNull(Count::parse('lots'));
    }

    public function test_tiktok_scraper(): void
    {
        Http::fake([
            'www.tiktok.com/@mia' => Http::response($this->tiktokPage('mia', 97005676)),
            'www.tiktok.com/@ghost' => Http::response($this->tiktokPage('ghost', 0, 10221)),
            'www.tiktok.com/@captcha' => Http::response('<html>verify</html>'),
        ]);

        $this->assertSame(97005676, $this->fetch('tiktok', 'mia'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('tiktok', 'ghost'));
        $this->assertSame(FetchFailed::BLOCKED, $this->fetch('tiktok', 'captcha'));
    }

    public function test_youtube_scraper_only_trusts_the_channels_own_page(): void
    {
        $page = fn ($h, $subs) => '<script>var ytInitialData = {"canonicalChannelUrl":"http://www.youtube.com/@'.$h.'"'.($subs ? ',"subscriberCountText":"'.$subs.' subscribers"' : '').'}</script>';
        Http::fake([
            'www.youtube.com/@mkbhd/about' => Http::response($page('MKBHD', '21.4M')),
            'www.youtube.com/@moved/about' => Http::response($page('YouTube', '46.8M')), // unknown handle → home page
            'www.youtube.com/@hidden/about' => Http::response($page('hidden', null)),
            'www.youtube.com/@gone/about' => Http::response('', 404),
        ]);

        $this->assertSame(21400000, $this->fetch('youtube', 'mkbhd'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('youtube', 'moved'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('youtube', 'hidden'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('youtube', 'gone'));
        Http::assertSent(fn ($r) => str_contains($r->header('Cookie')[0] ?? '', 'SOCS=CAI'));
    }

    public function test_facebook_scraper_reads_the_page_description(): void
    {
        Http::fake(['www.facebook.com/cocacola' => Http::response('<meta property="og:title" content="Coca-Cola"><meta property="og:description" content="Coca-Cola. 106,701,301 followers &#xb7; 1K talking about this.">')]);

        $this->assertSame(106701301, $this->fetch('facebook', 'cocacola'));
    }

    public function test_instagram_and_x_need_the_proxy(): void
    {
        $sources = app(FollowerSources::class);
        $this->assertFalse($sources->supports('instagram'));
        $this->assertFalse($sources->supports('x'));

        config(['socials.proxy.url' => 'http://u:p@proxy.test:7000']);
        $this->assertTrue($sources->supports('instagram'));
        $this->assertTrue($sources->supports('x'));
    }

    public function test_webshare_proxy_urls(): void
    {
        $this->assertNull(PageClient::proxyUrl());

        config(['socials.proxy.webshare' => ['username' => 'abcdwxyz-rotate', 'password' => 'p@ss:word', 'country' => 'US', 'host' => 'p.webshare.io', 'port' => 80]]);
        // Rotating by default (the pasted -rotate suffix is not doubled), sticky with a session.
        $this->assertSame('http://abcdwxyz-us-rotate:p%40ss%3Aword@p.webshare.io:80', PageClient::proxyUrl());
        $this->assertSame('http://abcdwxyz-us-4242:p%40ss%3Aword@p.webshare.io:80', PageClient::proxyUrl('4242'));
        $this->assertTrue(app(FollowerSources::class)->supports('instagram'));

        config(['socials.proxy.webshare.country' => '']);
        $this->assertSame('http://abcdwxyz-rotate:p%40ss%3Aword@p.webshare.io:80', PageClient::proxyUrl());

        // A fixed proxy (our relay) wins; no password = not configured.
        config(['socials.proxy.url' => 'socks5h://127.0.0.1:1080']);
        $this->assertSame('socks5h://127.0.0.1:1080', PageClient::proxyUrl('4242'));
        config(['socials.proxy.url' => null, 'socials.proxy.webshare.password' => '']);
        $this->assertNull(PageClient::proxyUrl());
    }

    public function test_instagram_goes_through_the_rotating_webshare_proxy(): void
    {
        config(['socials.proxy.webshare' => ['username' => 'abcdwxyz', 'password' => 'secret', 'country' => 'us', 'host' => 'p.webshare.io', 'port' => 80]]);
        $seen = null;
        Http::fake(function ($request, $options) use (&$seen) {
            $seen = $options['proxy'] ?? null;

            return Http::response(['data' => ['user' => ['username' => 'mia', 'edge_followed_by' => ['count' => 48211]]]]);
        });

        $this->assertSame(48211, $this->fetch('instagram', 'mia'));
        $this->assertSame('http://abcdwxyz-us-rotate:secret@p.webshare.io:80', $seen);
    }

    public function test_instagram_scraper(): void
    {
        config(['socials.proxy.url' => 'http://u:p@proxy.test:7000']);
        Http::fake([
            '*username=mia' => Http::response(['data' => ['user' => ['username' => 'mia', 'edge_followed_by' => ['count' => 48211]]]]),
            '*username=ghost' => Http::response(['data' => ['user' => null], 'status' => 'ok']),
            '*username=walled' => Http::response('<html>Log in</html>', 404),
        ]);

        $this->assertSame(48211, $this->fetch('instagram', 'mia'));
        $this->assertSame(FetchFailed::NOT_FOUND, $this->fetch('instagram', 'ghost'));
        $this->assertSame(FetchFailed::BLOCKED, $this->fetch('instagram', 'walled'));
    }

    public function test_daily_run_writes_crawled_counts_onto_every_account_with_that_handle(): void
    {
        $a = $this->makeInfluencer();
        $b = $this->makeInfluencer();
        $a->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'Mia', 'following_count' => 999999]);
        $b->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'mia', 'following_count' => 5]);
        $this->makeInfluencer()->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'ghost', 'following_count' => 500000]);
        Http::fake([
            'www.tiktok.com/@mia' => Http::response($this->tiktokPage('mia', 12345)),
            'www.tiktok.com/@ghost' => Http::response($this->tiktokPage('ghost', 0, 10221)),
        ]);

        $this->artisan('socials:refresh')->assertSuccessful();

        $this->assertSame([12345, 12345], InfluencerSocial::where('platform', 'tiktok')->whereRaw("lower(username) = 'mia'")->pluck('following_count')->all());
        $this->assertNotNull(InfluencerSocial::where('username', 'Mia')->value('verified_at'));
        // Misrepresentation guard: an account the platform says doesn't exist counts for nothing.
        $this->assertSame(0, InfluencerSocial::where('username', 'ghost')->value('following_count'));
        $this->assertSame('not_found', SocialLookup::where('handle', 'ghost')->value('status'));
        Http::assertSentCount(2); // one fetch per handle, not per account

        // Fresh lookups are not fetched again; backing-off ones neither.
        $this->artisan('socials:refresh')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_a_handle_that_cannot_be_real_keeps_no_old_number(): void
    {
        Http::fake();
        $creator = $this->makeInfluencer();
        $creator->socials()->delete();
        // Facebook's names have five characters or more: this one is never looked up.
        $account = $creator->socials()->create(['platform' => 'facebook', 'username' => 'EvA']);
        $old = fn () => InfluencerSocial::whereKey($account->id)->update(['following_count' => 50000000, 'verified_at' => null]);

        $old();
        app(FollowerSync::class)->run();
        $this->assertSame(0, $account->fresh()->following_count);

        $old();
        app(FollowerSync::class)->crawlCreator($creator->id);
        $this->assertSame(0, $account->fresh()->following_count);
        Http::assertNothingSent();
    }

    public function test_a_block_stops_the_platform_and_changes_no_number(): void
    {
        $p = $this->makeInfluencer();
        $p->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'one', 'following_count' => 700]);
        $p2 = $this->makeInfluencer();
        $p2->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'two', 'following_count' => 800]);
        Http::fake(['www.tiktok.com/*' => Http::response('<html>captcha</html>')]);

        $result = app(FollowerSync::class)->run();

        $this->assertArrayHasKey('tiktok', $result['stopped']);
        Http::assertSentCount(1);
        $this->assertSame(700, InfluencerSocial::where('username', 'one')->value('following_count'));
        $this->assertSame(0, SocialLookup::count()); // a block says nothing about the handle
    }

    public function test_an_offline_relay_skips_the_proxied_platforms(): void
    {
        config(['socials.proxy.url' => 'socks5h://127.0.0.1:1', 'socials.proxy.platforms' => ['instagram']]);
        $this->makeInfluencer(); // has an instagram handle
        Http::fake();

        $result = app(FollowerSync::class)->run();

        $this->assertSame('Proxy/relay offline', $result['stopped']['instagram']);
        Http::assertNothingSent();
    }

    public function test_direct_and_proxied_platforms_run_on_their_own_schedules(): void
    {
        config(['socials.proxy.url' => 'socks5h://127.0.0.1:1', 'socials.proxy.platforms' => ['instagram']]);
        $this->makeInfluencer()->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'mia', 'following_count' => 0]);
        Http::fake(['www.tiktok.com/@mia' => Http::response($this->tiktokPage('mia', 777))]);

        $direct = app(FollowerSync::class)->run(500, null, false);
        $this->assertSame(1, $direct['checked']);
        $this->assertArrayNotHasKey('instagram', $direct['stopped']); // not even looked at

        $proxied = app(FollowerSync::class)->run(15, null, true);
        $this->assertSame(0, $proxied['checked']);
        $this->assertSame(['instagram' => 'Proxy/relay offline'], $proxied['stopped']);

        $this->artisan('socials:refresh --route=sideways')->assertExitCode(2);
    }

    public function test_the_daily_limit_caps_fetches_per_platform(): void
    {
        config(['socials.daily_limits.tiktok' => 1]);
        foreach (['aa', 'bb'] as $h) {
            $this->makeInfluencer()->socials()->forceCreate(['platform' => 'tiktok', 'username' => $h, 'following_count' => 1]);
        }
        Http::fake(['www.tiktok.com/*' => fn ($r) => Http::response($this->tiktokPage(substr(parse_url($r->url(), PHP_URL_PATH), 2), 4000))]);

        $result = app(FollowerSync::class)->run();

        $this->assertSame(1, $result['checked']);
        $this->assertSame(1, $result['skipped']);
    }

    public function test_admin_sees_where_each_count_comes_from(): void
    {
        $creator = $this->makeInfluencer();
        $creator->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'mia', 'following_count' => 0]);
        SocialLookup::forceCreate(['platform' => 'tiktok', 'handle' => 'mia', 'followers' => 31337, 'status' => 'ok', 'checked_at' => now()]);

        $this->actingAs($this->makeUser('admin'))->get(route('admin.users.edit', $creator->user))->assertOk()
            ->assertSee('Verified by the crawler')
            ->assertSee('Not crawled right now') // the fixture's instagram, no proxy
            ->assertDontSee('[following_count]', false); // no count field, admins included
    }

    public function test_nobody_can_type_a_follower_count(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);
        $this->withoutDefer();
        Http::fake(['www.tiktok.com/@mia' => Http::response($this->tiktokPage('mia', 31337))]);
        SocialLookup::forceCreate(['platform' => 'youtube', 'handle' => 'mia', 'followers' => 777, 'status' => 'ok', 'checked_at' => now()]);

        $this->putJson('/api/v1/account/socials', ['socials' => [
            ['platform' => 'tiktok', 'username' => '@mia', 'following_count' => 9000000],
            ['platform' => 'x', 'username' => 'mia', 'following_count' => 4200],
            ['platform' => 'youtube', 'username' => 'mia', 'following_count' => 5],
        ]])->assertOk()
            ->assertJsonPath('socials.0.crawled', true)
            ->assertJsonPath('socials.1.crawled', false);

        // The immediate lookup replaced the 0 the save stored; the typed 9M never counted.
        $this->assertSame(31337, $creator->socials()->where('platform', 'tiktok')->value('following_count'));
        // X is not crawled without the proxy: 0, never the typed 4,200.
        $x = $creator->socials()->where('platform', 'x')->first();
        $this->assertSame(0, $x->following_count);
        $this->assertNull($x->verified_at);
        // A handle the crawler already knows starts from that reading.
        $this->assertSame(777, $creator->socials()->where('platform', 'youtube')->value('following_count'));
    }

    public function test_the_admin_socials_form_keeps_crawled_counts(): void
    {
        $creator = $this->makeInfluencer();
        SocialLookup::forceCreate(['platform' => 'tiktok', 'handle' => 'mia', 'followers' => 31337, 'status' => 'ok', 'checked_at' => now()]);
        $this->withoutDefer();
        Http::fake();

        $this->actingAs($this->makeUser('admin'))
            ->post(route('admin.users.socials.update', $creator->user), ['socials' => [
                ['platform' => 'tiktok', 'username' => 'mia', 'following_count' => 1],
                ['platform' => 'facebook', 'username' => 'nobodyhere', 'following_count' => 50000],
            ]])->assertRedirect();

        $this->assertSame(31337, $creator->socials()->where('platform', 'tiktok')->value('following_count'));
        $this->assertSame(0, $creator->socials()->where('platform', 'facebook')->value('following_count'));
    }

    public function test_the_admins_count_answers_at_once_and_says_later_what_came_of_it(): void
    {
        $creator = $this->makeInfluencer();
        $creator->syncSocials([['platform' => 'tiktok', 'username' => 'mia']]);
        SocialLookup::forceCreate(['platform' => 'tiktok', 'handle' => 'mia', 'followers' => 31337, 'status' => 'ok', 'checked_at' => now()]);
        Http::fake();
        $admin = $this->makeUser('admin');

        $this->withoutDefer();
        $this->actingAs($admin)->post(route('admin.users.crawl', $creator->user))
            ->assertRedirect()->assertSessionHas('admin_success', \App\Http\Controllers\Admin\UserController::COUNTING);

        $this->assertSame(31337, $creator->socials()->where('platform', 'tiktok')->value('following_count'));
        $this->assertStringContainsString('TikTok: ', (string) \App\Http\Controllers\Admin\UserController::counted('user:'.$creator->user->id));
        $this->actingAs($admin)->get(route('admin.users.edit', $creator->user))->assertOk()->assertSee('TikTok: ');
    }

    public function test_renaming_a_handle_resets_its_count(): void
    {
        $creator = $this->makeInfluencer(50000);
        $social = $creator->socials()->first();
        $social->update(['username' => 'somebodyelse']);

        $this->assertSame(0, $social->fresh()->following_count);
    }
}
