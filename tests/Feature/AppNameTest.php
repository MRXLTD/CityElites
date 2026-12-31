<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The product name comes from APP_NAME only: the served app page is filled in at request time. */
class AppNameTest extends TestCase
{
    private string $spa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spa = sys_get_temp_dir().'/spa-name-test-'.getmypid();
        @mkdir($this->spa);
        file_put_contents($this->spa.'/index.html', '<title>%APP_NAME%</title><meta name="application-name" content="%APP_NAME%">');
        config(['app.spa_build' => $this->spa]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spa);
        parent::tearDown();
    }

    public function test_the_app_page_carries_app_name_escaped(): void
    {
        config(['app.name' => 'Night & "Day"']);

        $this->get('/login')->assertOk()
            ->assertSee('<title>Night &amp; &quot;Day&quot;</title>', false)
            ->assertSee('<meta name="application-name" content="Night &amp; &quot;Day&quot;">', false)
            ->assertDontSee('%APP_NAME%', false);
    }

    /** An open page updates itself once it hears of a newer build (features/src/newBuild.ts). */
    public function test_every_answer_to_the_web_app_names_the_published_build(): void
    {
        $this->getJson('/api/v1/session')->assertHeaderMissing('X-Web-Build');

        file_put_contents($this->spa.'/index.html', '<script type="module" crossorigin src="/app/assets/index-C3NUwhVa.js"></script>');
        $this->getJson('/api/v1/session')->assertOk()->assertHeader('X-Web-Build', 'index-C3NUwhVa.js~en.1');
        $this->getJson('/api/v1/session', ['Authorization' => 'Bearer 1|x'])->assertHeaderMissing('X-Web-Build')->assertHeader('X-Words', 'en.1');
    }

    public function test_the_manifest_follows_app_name(): void
    {
        config(['app.name' => 'Some Club']);

        $this->get('/manifest.webmanifest')->assertOk()->assertJsonFragment(['name' => 'Some Club']);
    }
}
