<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Public codes in URLs (B/M/A users, E invitations, C collaborations), the
 * redirects from old numeric and legacy links, and the retired legacy UI.
 */
class PublicCodesAndLinksTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private Collaboration $collab;

    private string $spa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->creator = $this->makeInfluencer();
        $slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2]);
        $this->collab = app(CollaborationMachine::class)->request($this->creator, $this->offer, $slot, null, 1, null);

        // A stand-in React build, so SPA responses never depend on public/app.
        $this->spa = sys_get_temp_dir().'/spa-test-'.getmypid();
        @mkdir($this->spa);
        file_put_contents($this->spa.'/index.html', '<!doctype html><div id="root">spa</div>');
        config(['app.spa_build' => $this->spa, 'app.legacy_ui' => false]);
    }

    public function test_codes_have_the_type_prefix_and_never_use_i_or_o(): void
    {
        $this->assertMatchesRegularExpression('/^B[A-HJ-NP-Z]{4}$/', $this->brand->user->code);
        $this->assertMatchesRegularExpression('/^M[A-HJ-NP-Z]{4}$/', $this->creator->user->code);
        $this->assertMatchesRegularExpression('/^E[A-HJ-NP-Z]{4}$/', $this->offer->code);
        $this->assertMatchesRegularExpression('/^C[A-HJ-NP-Z]{4}$/', $this->collab->code);
        $admin = User::factory()->create(['account_type' => 'admin']);
        $this->assertStringStartsWith('A', $admin->code);

        for ($i = 0; $i < 200; $i++) {
            $code = PublicCode::generate('C', new Collaboration);
            $this->assertTrue(PublicCode::isCode($code));
            $this->assertDoesNotMatchRegularExpression('/[IO0-9a-z]/', $code);
        }
    }

    public function test_the_api_addresses_invitations_and_bookings_by_code_only(): void
    {
        $this->actingAs($this->creator->user);
        $this->getJson("/api/v1/invitations/{$this->offer->code}")->assertOk()->assertJsonPath('code', $this->offer->code);
        $this->getJson("/api/v1/invitations/{$this->offer->id}")->assertNotFound();
        $this->getJson("/api/v1/collaborations/{$this->collab->code}")->assertOk()->assertJsonPath('code', $this->collab->code);
        $this->getJson("/api/v1/collaborations/{$this->collab->id}")->assertNotFound();
        $this->getJson('/api/v1/me')->assertJsonPath('code', $this->creator->user->code);
    }

    public function test_old_numeric_app_links_redirect_to_codes_for_the_parties_only(): void
    {
        $this->actingAs($this->creator->user)->get("/bookings/{$this->collab->id}")->assertRedirect("/bookings/{$this->collab->code}");
        $this->actingAs($this->creator->user)->get("/bookings/{$this->collab->id}/pass")->assertRedirect("/bookings/{$this->collab->code}/pass");
        $this->actingAs($this->creator->user)->get("/inbox/{$this->collab->id}")->assertRedirect("/inbox/{$this->collab->code}");
        $this->actingAs($this->brand->user)->get("/requests/{$this->collab->id}")->assertRedirect("/requests/{$this->collab->code}");
        $this->actingAs($this->creator->user)->get("/explore/{$this->offer->id}")->assertRedirect("/discover/{$this->offer->code}");
        $this->actingAs($this->creator->user)->get("/discover/{$this->offer->id}")->assertRedirect("/discover/{$this->offer->code}");
        $this->actingAs($this->brand->user)->get("/invitations/{$this->offer->id}")->assertRedirect("/invitations/{$this->offer->code}");

        $stranger = $this->makeInfluencer();
        $this->actingAs($stranger->user)->get("/bookings/{$this->collab->id}")->assertRedirect('/bookings');
    }

    public function test_discover_moved_from_explore_and_stored_links_follow(): void
    {
        $this->actingAs($this->creator->user)->get('/explore')->assertStatus(301)->assertRedirect('/discover');
        $this->actingAs($this->creator->user)->get("/explore/{$this->offer->code}")->assertStatus(301)->assertRedirect("/discover/{$this->offer->code}");
        $this->assertContains('discover', \App\Models\User::reservedUsernames());
        $this->assertContains('explore', \App\Models\User::reservedUsernames());

        $note = \App\Models\AppNotification::query()->forceCreate(['user_id' => $this->creator->user_id, 'type' => 'x', 'title' => 'x', 'url' => "/explore/{$this->offer->code}"]);
        $keep = \App\Models\AppNotification::query()->forceCreate(['user_id' => $this->creator->user_id, 'type' => 'x', 'title' => 'x', 'url' => '/explorers-club']);
        (require database_path('migrations/2026_11_20_130000_move_explore_links_to_discover.php'))->up();
        $this->assertSame("/discover/{$this->offer->code}", $note->fresh()->url);
        $this->assertSame('/explorers-club', $keep->fresh()->url);
    }

    public function test_profiles_live_at_the_root_and_old_links_and_codes_lead_there(): void
    {
        $username = $this->creator->user->username;
        $this->actingAs($this->brand->user)->get("/{$username}")->assertOk()->assertSee('id="root"', false);
        $this->get('/no-such-member-here')->assertNotFound();
        $this->get("/members/{$username}")->assertRedirect("/{$username}");
        $this->get('/'.$this->creator->user->code)->assertRedirect("/{$username}");
        $this->get('/'.$this->brand->user->code)->assertRedirect('/'.$this->brand->user->username);
    }

    public function test_deep_links_with_parameters_serve_the_app(): void
    {
        foreach (['/password/reset/abc123?email=a%40b.c', '/welcome/sometoken', "/bookings/{$this->collab->code}", "/discover/{$this->offer->code}/x", '/discover', '/me/account'] as $path) {
            $this->get($path)->assertOk()->assertSee('id="root"', false);
        }
    }

    public function test_legacy_screens_redirect_into_the_new_app(): void
    {
        $user = $this->creator->user;
        foreach ([
            '/classic' => '/', '/dashboard' => '/', '/classic/discover' => '/discover', '/campaigns/1/details' => '/discover', '/offers' => '/bookings',
            '/offers/12' => '/bookings', '/applications' => '/requests', '/chats' => '/inbox', '/chats/123' => '/inbox',
            '/notifications' => '/activity', '/account' => '/me/account', '/app-settings' => '/settings/app',
            '/campaigns' => '/invitations', '/register' => '/join', '/forgot-password' => '/password/forgot',
        ] as $from => $to) {
            $this->actingAs($user)->get($from)->assertStatus(301)->assertRedirect($to);
        }

        $this->get("/campaigns/{$this->offer->campaign_id}/offers/{$this->offer->id}/edit")->assertRedirect("/invitations/{$this->offer->code}");
        $this->get('/classic/'.$this->brand->user->username)->assertRedirect('/'.$this->brand->user->username);
        $this->get('/reset-password/tok123?email=a%40b.c')->assertRedirect('/password/reset/tok123?email=a%40b.c');

        // Legacy endpoints are gone; brand location setup moved into the app.
        $this->actingAs($user)->postJson('/applications', [])->assertNotFound();
        $this->actingAs($user)->getJson('/notifications/poll')->assertNotFound();
        $this->actingAs($this->brand->user)->get('/onboarding/location')->assertRedirect('/house/locations');
        $this->actingAs($this->brand->user)->postJson('/onboarding/location', [])->assertNotFound();
        $this->actingAs($this->brand->user)->get('/house/locations')->assertOk()->assertSee('id="root"', false);
    }

    public function test_the_legacy_ui_still_renders_where_it_is_kept_for_reference(): void
    {
        config(['app.legacy_ui' => true]);
        $this->actingAs($this->creator->user)->get('/dashboard')->assertOk();
        $this->actingAs($this->creator->user)->get('/classic/'.$this->brand->user->username)->assertOk()->assertSee($this->brand->business_name);
        // Even here, root profiles are the new app.
        $this->actingAs($this->creator->user)->get('/'.$this->brand->user->username)->assertSee('id="root"', false);
    }

    public function test_stored_notification_links_are_rewritten_to_codes(): void
    {
        $migration = require database_path('migrations/2026_11_20_100000_add_public_codes.php');
        $rewrite = (new \ReflectionMethod($migration, 'rewrite'));
        $collab = [$this->collab->id => $this->collab->code];
        $offer = [$this->offer->id => $this->offer->code];

        $this->assertSame("/bookings/{$this->collab->code}", $rewrite->invoke($migration, "/bookings/{$this->collab->id}", $collab, $offer));
        $this->assertSame("/inbox/{$this->collab->code}", $rewrite->invoke($migration, "https://x.test/inbox/{$this->collab->id}", $collab, $offer));
        $this->assertSame("/explore/{$this->offer->code}", $rewrite->invoke($migration, "/explore/{$this->offer->id}", $collab, $offer));
        $this->assertSame('/inbox', $rewrite->invoke($migration, 'https://x.test/chats/44', $collab, $offer));
        $this->assertSame("/inbox/{$this->collab->code}", $rewrite->invoke($migration, "/app/inbox/{$this->collab->id}", $collab, $offer));
        $this->assertSame('/requests', $rewrite->invoke($migration, '/requests/999999', $collab, $offer));
    }

    public function test_new_notifications_link_by_code(): void
    {
        app(CollaborationMachine::class)->accept($this->collab->fresh(), $this->brand->user);
        $n = AppNotification::query()->where('user_id', $this->creator->user->id)->latest('id')->first();
        $this->assertSame("/bookings/{$this->collab->code}", $n->url);
    }

    public function test_password_reset_from_the_new_app(): void
    {
        Notification::fake();
        $user = $this->creator->user;

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(202);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(202);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user, &$token) {
            $token = $n->token;
            $url = $n->toMail($user)->actionUrl;

            return str_contains($url, '/password/reset/'.$n->token.'?email=');
        });

        $this->postJson('/api/v1/auth/reset-password', ['token' => 'wrong', 'email' => $user->email, 'password' => 'N3w-passw0rd!', 'password_confirmation' => 'N3w-passw0rd!'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_link');
        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'N3w-passw0rd!', 'password_confirmation' => 'N3w-passw0rd!'])
            ->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'N3w-passw0rd!'])->assertOk();
    }
}
