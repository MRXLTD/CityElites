<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EnvFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** /download: its App Store and Google Play buttons lead where Admin → Settings says, and nowhere until then. */
class DownloadPageTest extends TestCase
{
    use RefreshDatabase;

    private string $spa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spa = sys_get_temp_dir().'/spa-download-test-'.getmypid();
        @mkdir($this->spa);
        file_put_contents($this->spa.'/index.html', '<head><title>%APP_NAME%</title></head>');
        config(['app.spa_build' => $this->spa, 'app.legacy_ui' => false]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spa);
        parent::tearDown();
    }

    public function test_the_page_has_no_store_links_until_an_admin_fills_them_in(): void
    {
        config(['app.stores' => ['ios' => null, 'android' => '']]);
        $this->get('/download')->assertOk()->assertDontSee('name="store-', false);

        config(['app.stores' => ['ios' => 'https://apps.apple.com/app/id1?a=1&b="2"', 'android' => 'https://play.google.com/store/apps/details?id=x']]);
        $this->get('/download')->assertOk()
            ->assertSee('<meta name="store-ios" content="https://apps.apple.com/app/id1?a=1&amp;b=&quot;2&quot;" />', false)
            ->assertSee('<meta name="store-android" content="https://play.google.com/store/apps/details?id=x" />', false);
    }

    public function test_only_a_web_address_ever_becomes_a_link(): void
    {
        config(['app.stores' => ['ios' => 'javascript:alert(1)', 'android' => 'http://play.google.com/x']]);
        $this->get('/download')->assertOk()->assertDontSee('name="store-', false);
    }

    public function test_an_admin_fills_in_the_store_links(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "APP_NAME=Club\n");
        $this->app->instance(EnvFileService::class, new EnvFileService($env));
        $this->beforeApplicationDestroyed(function () use ($env) {
            @unlink($env);
            File::deleteDirectory($env.'-backups');
        });
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('App Store link')->assertSee('Google Play link');

        // Left empty, no line is written for them.
        $this->post(route('admin.settings.update'), ['env' => ['APP_NAME' => 'Club', 'APP_STORE_URL' => '', 'GOOGLE_PLAY_URL' => null]])->assertSessionHasNoErrors();
        $this->assertSame("APP_NAME=Club\n", file_get_contents($env));

        $this->post(route('admin.settings.update'), ['env' => ['APP_STORE_URL' => 'apps.apple.com/app/id1']])->assertSessionHasErrors('env.APP_STORE_URL');
        $this->post(route('admin.settings.update'), ['env' => ['APP_STORE_URL' => 'https://apps.apple.com/app/id1']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('APP_STORE_URL=https://apps.apple.com/app/id1', file_get_contents($env));
    }
}
