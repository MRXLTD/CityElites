<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * The look (mode + accent) belongs to the account: the app page carries the
 * signed-in member's, and a guest's page carries none, so the client shows
 * the default look whoever used the browser before.
 */
class AppearanceTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private string $spa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spa = sys_get_temp_dir().'/spa-appearance-test-'.getmypid();
        @mkdir($this->spa);
        file_put_contents($this->spa.'/index.html', '<html><head><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" /><title>%APP_NAME%</title></head><body></body></html>');
        config(['app.spa_build' => $this->spa, 'app.legacy_ui' => false]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spa);
        parent::tearDown();
    }

    public function test_a_members_page_carries_their_appearance(): void
    {
        $member = $this->makeUser('influencer', ['theme_mode' => 'light', 'accent_color' => 'purple']);

        $page = $this->actingAs($member)->get('/discover')->assertOk();

        $page->assertSee('<meta name="appearance" data-mode="light" data-accent="purple" /></head>', false);
        $this->assertStringContainsString('private', (string) $page->headers->get('Cache-Control'));
        $page->assertSee('status-bar-style" content="default"', false);
    }

    public function test_the_clock_lies_over_the_page_only_where_the_page_is_dark(): void
    {
        $this->get('/discover')->assertSee('status-bar-style" content="black-translucent"', false);
        $this->actingAs($this->makeUser('influencer', ['theme_mode' => 'dark']))->get('/discover')
            ->assertSee('status-bar-style" content="black-translucent"', false);
    }

    public function test_a_profile_page_carries_the_viewers_appearance_not_the_profiles(): void
    {
        $viewer = $this->makeUser('brand', ['theme_mode' => 'auto', 'accent_color' => 'teal']);
        $other = $this->makeUser('influencer', ['theme_mode' => 'light', 'accent_color' => 'red']);

        $this->actingAs($viewer)->get('/'.$other->username)
            ->assertSee('data-mode="auto" data-accent="teal"', false)
            ->assertDontSee('data-accent="red"', false);
    }

    public function test_a_guests_page_carries_no_appearance(): void
    {
        $this->makeUser('influencer', ['theme_mode' => 'light', 'accent_color' => 'purple']);

        foreach (['/', '/login', '/discover'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('name="appearance"', false);
        }
    }

    public function test_after_logging_out_the_page_carries_no_appearance(): void
    {
        $member = $this->makeUser('influencer', ['theme_mode' => 'light', 'accent_color' => 'purple']);

        $this->actingAs($member, 'web')->get('/login')->assertSee('data-accent="purple"', false);
        $this->postJson('/api/v1/auth/logout')->assertSuccessful();
        $this->app['auth']->forgetGuards();

        $this->get('/login')->assertOk()->assertDontSee('name="appearance"', false);
    }
}
