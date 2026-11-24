<?php

namespace Tests\Feature\Membership;

use App\Domain\Membership\MembershipRequest;
use App\Mail\MembershipDecision;
use App\Mail\MembershipInvite;
use App\Models\ContentNiche;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private ContentNiche $niche;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        RateLimiter::clear('join:127.0.0.1');
        $this->niche = ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
    }

    private function creatorForm(array $o = []): array
    {
        return array_merge([
            'type' => 'creator',
            'email' => 'elena@studio.test',
            'name' => 'Elena Vasiljeva',
            'handle' => 'elena-v',
            'city' => 'Riga',
            'why' => 'I make travel and food content for a Baltic audience and love tasting menus.',
            'socials' => [['platform' => 'instagram', 'username' => '@Elena.V', 'followers' => 12400]], // a typed number is ignored
            'niche_ids' => [$this->niche->id],
        ], $o);
    }

    private function brandForm(array $o = []): array
    {
        return array_merge([
            'type' => 'brand',
            'email' => 'laura@maison.test',
            'name' => 'Laura Ozola',
            'business_name' => 'Maison Verde',
            'phone' => '+37129001122',
            'city' => 'Riga',
            'website' => 'https://maison.test',
            'registration_number' => '40103123456',
            'why' => 'A fine dining room in Old Town looking for creators who care about food.',
        ], $o);
    }

    private function approve(MembershipRequest $r): string
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/approve")->assertRedirect()->assertSessionHas('admin_success');
        $url = null;
        Mail::assertSent(MembershipInvite::class, function (MembershipInvite $m) use (&$url) {
            $url = $m->url;

            return true;
        });

        return basename((string) $url);
    }

    // ---- asking ------------------------------------------------------

    public function test_options_are_public(): void
    {
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('niches.0.name', 'Food');
    }

    public function test_a_creator_request_is_stored_with_normalised_data_and_proof(): void
    {
        $this->post('/api/v1/join', $this->creatorForm(['proof' => UploadedFile::fake()->image('stats.png', 800, 600)]), ['Accept' => 'application/json'])
            ->assertStatus(202)->assertJsonPath('status', 'received');

        $r = MembershipRequest::query()->firstOrFail();
        $this->assertSame('pending', $r->status);
        $this->assertSame('elena-v', $r->handle);
        $this->assertSame('elena.v', $r->details['socials'][0]['username']);
        $this->assertTrue(Storage::disk('local')->exists($r->proof_path));
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_brand_request_is_stored(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm())->assertStatus(202);

        $r = MembershipRequest::query()->firstOrFail();
        $this->assertSame('brand', $r->type);
        $this->assertSame('Maison Verde', $r->business_name);
        $this->assertSame('40103123456', $r->details['registration_number']);
    }

    public function test_the_form_is_validated(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm(['handle' => 'Bad Handle!']))->assertStatus(422)->assertJsonValidationErrors('handle');
        $this->postJson('/api/v1/join', $this->creatorForm(['handle' => 'admin']))->assertStatus(422)->assertJsonValidationErrors('handle');
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => []]))->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/join', $this->creatorForm(['why' => 'too short']))->assertStatus(422)->assertJsonValidationErrors('why');
        $this->postJson('/api/v1/join', $this->brandForm(['business_name' => '']))->assertStatus(422)->assertJsonValidationErrors('business_name');
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    public function test_a_taken_handle_is_refused_and_existing_emails_are_not_revealed(): void
    {
        $existing = $this->makeUser('influencer', ['username' => 'elena-v', 'email' => 'someone@members.test']);
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(422)->assertJsonValidationErrors('handle');

        // An address that already has an account looks exactly like success, and stores nothing.
        $this->postJson('/api/v1/join', $this->creatorForm(['handle' => 'other-handle', 'email' => $existing->email]))->assertStatus(202);
        $this->assertSame(0, MembershipRequest::query()->count());

        // Asking twice keeps one open request.
        $this->postJson('/api/v1/join', $this->creatorForm(['handle' => 'new-one']))->assertStatus(202);
        $this->postJson('/api/v1/join', $this->creatorForm(['handle' => 'new-two']))->assertStatus(202);
        $this->assertSame(1, MembershipRequest::query()->count());
    }

    public function test_requests_are_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/join', $this->brandForm(['email' => "b$i@maison.test"]))->assertStatus(202);
        }

        $this->postJson('/api/v1/join', $this->brandForm(['email' => 'b9@maison.test']))->assertStatus(429);
    }

    // ---- review ------------------------------------------------------

    public function test_only_admins_see_the_queue(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm());
        $r = MembershipRequest::query()->firstOrFail();

        $this->actingAs($this->makeUser('brand'))->get('/admin/membership')->assertNotFound();
        $this->actingAs($this->makeUser('influencer'))->post("/admin/membership/{$r->id}/approve")->assertNotFound();
        $this->assertSame('pending', $r->fresh()->status);
    }

    public function test_the_queue_shows_evidence_and_the_private_proof_only_to_admins(): void
    {
        $this->post('/api/v1/join', $this->creatorForm(['proof' => UploadedFile::fake()->image('stats.png')]), ['Accept' => 'application/json']);
        $r = MembershipRequest::query()->firstOrFail();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin/membership')->assertOk()->assertSee('Elena Vasiljeva');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk()->assertSee('elena.v')->assertDontSee('12,400')->assertSee('Food')->assertSee('Approve and send invitation');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}/proof")->assertOk();
        $this->actingAs($this->makeUser('influencer'))->get("/admin/membership/{$r->id}/proof")->assertNotFound();
    }

    public function test_declining_and_waitlisting_email_the_applicant_and_close_the_review(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm());
        $r = MembershipRequest::query()->firstOrFail();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/waitlist", ['reason' => 'We are admitting new members in small groups.'])->assertSessionHas('admin_success');
        $this->assertSame('waitlisted', $r->fresh()->status);
        Mail::assertSent(MembershipDecision::class, fn ($m) => $m->hasTo('laura@maison.test'));

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'Not the right fit.'])->assertSessionHas('admin_success');
        $this->assertSame('declined', $r->fresh()->status);

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/approve")->assertSessionHas('admin_error');
        $this->assertSame('declined', $r->fresh()->status);

        // A declined applicant may ask again.
        $this->postJson('/api/v1/join', $this->brandForm())->assertStatus(202);
        $this->assertSame(2, MembershipRequest::query()->count());
    }

    // ---- accepting ---------------------------------------------------

    public function test_approval_emails_a_one_time_link_and_accepting_creates_a_ready_to_use_creator(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm());
        $r = MembershipRequest::query()->firstOrFail();
        $token = $this->approve($r);

        $this->getJson("/api/v1/join/invitation/{$token}")->assertOk()->assertJsonPath('email', 'elena@studio.test')->assertJsonPath('type', 'creator');

        $this->postJson('/api/v1/join/accept', ['token' => $token, 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'])
            ->assertCreated()->assertJsonPath('user.account_type', 'influencer');

        $user = User::query()->where('email', 'elena@studio.test')->firstOrFail();
        $this->assertSame('elena-v', $user->username);
        $this->assertSame(2, (int) $user->account_status);
        $this->assertNotNull($user->email_verified_at);
        $profile = $user->influencerProfile;
        $this->assertNotNull($profile->profile_completed_at);
        // The typed 12,400 never counts: the handle starts at 0 until crawled.
        $this->assertSame('elena.v', $profile->socials()->value('username'));
        $this->assertSame(0, (int) $profile->socials()->max('following_count'));
        $this->assertSame([$this->niche->id], $profile->niches()->pluck('content_niche_id')->all());
        $this->assertNotNull($r->fresh()->accepted_at);

        // Signed in, and the link is dead.
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->getJson("/api/v1/join/invitation/{$token}")->assertNotFound();
        $this->postJson('/api/v1/join/accept', ['token' => $token, 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'])->assertNotFound();
    }

    public function test_accepting_a_brand_creates_the_profile_to_finish_setup(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm());
        $token = $this->approve(MembershipRequest::query()->firstOrFail());

        $this->postJson('/api/v1/join/accept', ['token' => $token, 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass', 'device_name' => 'iPhone'])
            ->assertCreated()->assertJsonPath('user.account_type', 'brand')->assertJsonStructure(['token']);

        $user = User::query()->where('email', 'laura@maison.test')->firstOrFail();
        $this->assertSame('Maison Verde', $user->brandProfile->business_name);
        $this->assertSame('+37129001122', $user->brandProfile->contact_phone);
        $this->assertNull($user->brandProfile->profile_completed_at);
    }

    public function test_bad_expired_and_short_password_attempts_fail(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm());
        $r = MembershipRequest::query()->firstOrFail();
        $token = $this->approve($r);

        $this->postJson('/api/v1/join/accept', ['token' => $token, 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
        $this->postJson('/api/v1/join/accept', ['token' => 'nope', 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'])->assertNotFound();

        $r->fresh()->forceFill(['invite_expires_at' => now()->subMinute()])->save();
        $this->getJson("/api/v1/join/invitation/{$token}")->assertNotFound();
        $this->assertSame(0, User::query()->where('email', 'laura@maison.test')->count());
    }

    public function test_a_handle_taken_in_the_meantime_gets_a_suffix(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm());
        $token = $this->approve(MembershipRequest::query()->firstOrFail());
        $this->makeUser('influencer', ['username' => 'elena-v']);

        $this->postJson('/api/v1/join/accept', ['token' => $token, 'password' => 'a-strong-pass', 'password_confirmation' => 'a-strong-pass'])->assertCreated();

        $this->assertMatchesRegularExpression('/^elena-v-\d{3}$/', User::query()->where('email', 'elena@studio.test')->value('username'));
    }

    public function test_resending_replaces_the_old_link(): void
    {
        $this->postJson('/api/v1/join', $this->brandForm());
        $r = MembershipRequest::query()->firstOrFail();
        $old = $this->approve($r);
        Mail::fake();

        $this->actingAs($this->makeUser('admin'))->post("/admin/membership/{$r->id}/resend")->assertSessionHas('admin_success');
        $new = null;
        Mail::assertSent(MembershipInvite::class, function ($m) use (&$new) {
            $new = basename($m->url);

            return true;
        });

        $this->getJson("/api/v1/join/invitation/{$old}")->assertNotFound();
        $this->getJson("/api/v1/join/invitation/{$new}")->assertOk();
    }

    public function test_legacy_open_registration_can_be_closed_at_cutover(): void
    {
        config(['membership.open_registration' => false]);

        $this->post('/register', ['name' => 'X Y', 'email' => 'x@y.test', 'account_type' => 'influencer', 'password' => 'password123', 'password_confirmation' => 'password123'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(0, User::query()->where('email', 'x@y.test')->count());
    }

    public function test_options_offer_every_platform_the_app_knows_once_each(): void
    {
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('platforms', \App\Http\Controllers\Api\V1\AccountController::PLATFORMS);
        // Two handles on one platform would fail when the account is created: refused up front.
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => [['platform' => 'x', 'username' => 'a'], ['platform' => 'x', 'username' => 'b']]]))->assertStatus(422);
    }

    public function test_an_older_request_with_a_platform_twice_can_still_join(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);
        $r = MembershipRequest::query()->sole();
        $r->forceFill(['details' => ['socials' => [['platform' => 'x', 'username' => 'a'], ['platform' => 'x', 'username' => 'b']], 'niche_ids' => [$this->niche->id, $this->niche->id]] + $r->details])->save();
        $this->postJson('/api/v1/join/accept', ['token' => $this->approve($r), 'password' => 'a long password', 'password_confirmation' => 'a long password', 'device_name' => 'phone'])->assertCreated();
    }

    public function test_admin_declines_in_their_own_words_reconsiders_and_withdraws(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);
        $r = MembershipRequest::query()->sole();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => '', 'own_reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'A template', 'own_reason' => 'We would love to see you next spring.'])->assertSessionHas('admin_success');
        $this->assertSame('We would love to see you next spring.', $r->refresh()->decision_reason);

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/reopen")->assertSessionHas('admin_success');
        $this->assertSame('pending', $r->refresh()->status);
        Mail::assertSentCount(1);

        // Withdrawing an approval kills its link.
        $token = $this->approve($r);
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/reopen")->assertSessionHas('admin_success');
        $this->getJson("/api/v1/join/invitation/{$token}")->assertNotFound();
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk();

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/note", ['admin_note' => 'Met at the fair'])->assertSessionHas('admin_success');
        $this->assertSame('Met at the fair', $r->refresh()->admin_note);
    }

    public function test_admin_deletes_a_request_with_its_screenshot(): void
    {
        $this->post('/api/v1/join', $this->creatorForm(['proof' => UploadedFile::fake()->image('stats.png')]), ['Accept' => 'application/json'])->assertStatus(202);
        $r = MembershipRequest::query()->sole();
        Storage::disk('local')->assertExists($r->proof_path);
        $this->actingAs($this->makeUser('admin'))->delete("/admin/membership/{$r->id}")->assertRedirect('/admin/membership');
        Storage::disk('local')->assertMissing($r->proof_path);
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    public function test_the_city_in_the_request_becomes_the_home_city(): void
    {
        foreach ([['Riga', 'Latvia', 600000, 'a'], ['Riga', 'United States', 900000, 'b']] as [$name, $country, $population, $id]) {
            \App\Models\Location::forceCreate(['name' => $name, 'country' => $country, 'country_code' => strtoupper(substr($country, 0, 2)), 'population' => $population, 'latitude' => 1, 'longitude' => 1, 'provider' => 'test', 'external_id' => $id]);
        }
        $this->postJson('/api/v1/join', $this->creatorForm(['city' => 'riga, Latvia']))->assertStatus(202);
        $this->postJson('/api/v1/join/accept', ['token' => $this->approve(MembershipRequest::query()->sole()), 'password' => 'a long password', 'password_confirmation' => 'a long password', 'device_name' => 'phone'])->assertCreated();
        $this->assertSame('Latvia', User::query()->where('username', 'elena-v')->sole()->influencerProfile->locations()->with('location')->sole()->location->country);
    }
}
