<?php

namespace Tests\Feature;

use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Every main screen renders (HTTP 200, full layout) for both account types
 * against a populated fixture — the automated version of the "real Tinker
 * page render" check CLAUDE.md asks for after every UI change. Catches
 * Blade compile errors, missing variables and broken relations; it can't
 * catch layout/animation problems, which still need a live browser pass.
 */
class PageRenderTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_every_main_page_renders_for_both_roles(): void
    {
        $brand = $this->makeBrand();
        $influencer = $this->makeInfluencer();
        $offer = $this->makeOffer($brand);
        $application = $this->makeApplication($offer, $influencer, ['status' => 'accepted']);
        Visit::forceCreate([
            'application_id' => $application->id,
            'status' => 'no_show',
            'scheduled_date' => now()->subDays(2)->toDateString(),
        ]);
        $this->makeApplication($this->makeOffer($brand), $this->makeInfluencer());
        $conversation = $application->conversation;

        $brandPages = ['/dashboard', '/campaigns', "/campaigns/{$offer->campaign_id}/offers", '/applications',
            '/applications?status=all&type=all', '/chats', "/chats/{$conversation->id}", '/notifications',
            '/account', '/app-settings', '/classic/'.$brand->user->username, '/classic/'.$influencer->user->username];

        $influencerPages = ['/dashboard', '/classic/discover', '/offers', '/offers?status=expired', '/chats',
            "/chats/{$conversation->id}", '/notifications', '/account', '/app-settings',
            '/classic/'.$influencer->user->username, '/classic/'.$brand->user->username];

        foreach ($brandPages as $path) {
            $this->assertPageHealthy($this->actingAs($brand->user)->get($path)->assertOk()->getContent(), "brand {$path}");
        }

        foreach ($influencerPages as $path) {
            $this->assertPageHealthy($this->actingAs($influencer->user)->get($path)->assertOk()->getContent(), "influencer {$path}");
        }

        $this->actingAs($influencer->user)->get('/offers')->assertSee('No-Show')->assertDontSee('No_show');
    }

    /**
     * The checks CLAUDE.md used to list as a manual post-change ritual:
     *  - every inline <script> parses (`node --check`) — unresolved Blade or
     *    a stray brace in a page script otherwise only shows up live;
     *  - every static <ion-icon name> has its SVG vendored (a missing file
     *    is a silently blank icon, never an error);
     *  - every directly-dereferenced getElementById('literal').x resolves
     *    to an element on that page.
     */
    private function assertPageHealthy(string $html, string $label): void
    {
        preg_match_all('#<script(?![^>]*\bsrc=)(?![^>]*type="(?:module|application/(?:ld\+)?json)")[^>]*>(.*?)</script>#is', $html, $scripts);
        $node = '/opt/plesk/node/24/bin/node';

        if (is_executable($node)) {
            foreach ($scripts[1] as $i => $js) {
                $tmp = tempnam(sys_get_temp_dir(), 'pagejs').'.js';
                file_put_contents($tmp, $js);
                exec(escapeshellarg($node).' --check '.escapeshellarg($tmp).' 2>&1', $out, $code);
                unlink($tmp);
                $this->assertSame(0, $code, "{$label}: inline script #{$i} has a syntax error:\n".implode("\n", array_slice($out, 0, 6)));
                $out = [];
            }
        }

        preg_match_all('#<ion-icon[^>]*\bname="([a-z0-9-]+)"#', $html, $icons);
        foreach (array_unique($icons[1]) as $icon) {
            $this->assertFileExists(public_path("gfx/scripts/ionicons/svg/{$icon}.svg"), "{$label}: <ion-icon name=\"{$icon}\"> has no vendored SVG — curl it from unpkg (see CLAUDE.md).");
        }

        preg_match_all('#\bid="([^"]+)"#', $html, $ids);
        $ids = array_flip($ids[1]);
        $js = implode("\n", $scripts[1]);
        // A missing element is fine when it's conditionally rendered and
        // the script null-guards it (the usual pattern here, often guarded
        // indirectly, which no static check can follow). What always
        // throws is dereferencing the lookup directly —
        // getElementById('x').addEventListener(...) — the "X is null"
        // crash class from Standing gotchas > Turbo Drive.
        preg_match_all("#getElementById\\('([A-Za-z0-9_-]+)'\\)\\s*\\.#", $js, $lookups);
        foreach (array_unique($lookups[1]) as $id) {
            $this->assertArrayHasKey($id, $ids, "{$label}: getElementById('{$id}') is dereferenced directly but no such element exists on this page.");
        }
    }

    public function test_guest_pages_render(): void
    {
        $brand = $this->makeBrand();

        $this->get('/')->assertOk();
        $this->get('/classic/'.$brand->user->username)->assertOk();
    }

    public function test_admin_pages_render(): void
    {
        $admin = $this->makeUser('admin');
        $offer = $this->makeOffer($this->makeBrand());
        $application = $this->makeApplication($offer, $this->makeInfluencer());

        foreach (['/admin', '/admin/users', '/admin/campaigns', '/admin/applications',
            "/admin/applications/{$application->id}", "/admin/campaigns/{$offer->campaign_id}/edit",
            "/admin/users/{$application->influencerProfile->user->code}/edit", '/admin/settings'] as $path) {
            $this->actingAs($admin)->get($path)->assertOk();
        }
    }
}
