<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** What the server says when something goes wrong looks like the club, not like the framework (user decision 2026-12-30). */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_error_has_our_own_page(): void
    {
        config(['app.debug' => false, 'app.name' => 'Some Club']);
        Route::get('/broken/{status}', fn (int $status) => abort($status));
        Route::get('/broken-code/now', fn () => throw new \RuntimeException('a secret'));

        foreach ([403 => 'This page isn’t for you', 404 => 'Page not found', 419 => 'This page was open too long', 429 => 'One moment, please', 500 => 'Something broke on our side', 503 => 'We’re polishing a few things', 418 => 'That didn’t work', 502 => 'Something broke on our side'] as $status => $title) {
            $this->get("/broken/{$status}")->assertStatus($status)->assertSee($title)->assertSee('Some <b>Club</b>', false)->assertDontSee('Laravel');
        }
        $this->withExceptionHandling()->get('/broken-code/now')->assertStatus(500)->assertSee('Something broke on our side')->assertDontSee('a secret')->assertSee('Try again');
        $this->get('/no/such/page')->assertNotFound()->assertSee('To the home page')->assertDontSee('Try again');
        // In our own typefaces, whose files are there (user decision 2026-12-31).
        preg_match_all("#url\('(/gfx/fonts/[^']+)'\)#", (string) $this->get('/no/such/page')->assertSee('Inter,system-ui', false)->getContent(), $files);
        $this->assertCount(2, $files[1]);
        foreach ($files[1] as $file) {
            $this->assertFileExists(public_path($file));
        }
        // The API still answers in words for the apps.
        $this->getJson('/api/v1/no/such/thing')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }
}
