<?php

namespace Tests\Feature\Membership;

use App\Domain\Membership\MembershipRequest;
use App\Mail\MembershipDecision;
use App\Mail\JoinCodeMail;
use App\Mail\LoginCodeMail;
use App\Mail\MembershipWelcome;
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
            'email' => 'elena@studio.test',
            'name' => 'Elena Vasiljeva',
            'city' => 'Riga',
            'born_on' => '1995-03-14',
            'socials' => [['platform' => 'instagram', 'username' => '@Elena.V', 'followers' => 12400]], // a typed number is ignored
            'niche_ids' => [$this->niche->id],
        ], $o);
    }

    /** An older brand request, from before brands registered themselves. */
    private function brandRequest(): MembershipRequest
    {
        return MembershipRequest::query()->create([
            'type' => 'brand', 'email' => 'laura@maison.test', 'name' => 'Laura Ozola', 'business_name' => 'Maison Verde',
            'details' => ['city' => 'Riga', 'why' => 'Fine dining.', 'phone' => '+37129001122'],
        ]);
    }

    private function request(): MembershipRequest
    {
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);

        return MembershipRequest::query()->sole();
    }

    /** Approves as an admin; returns the new member. */
    private function approve(MembershipRequest $r): User
    {
        $this->actingAs($this->makeUser('admin'))->post("/admin/membership/{$r->id}/approve")->assertRedirect()->assertSessionHas('admin_success');
        auth()->forgetGuards();

        return $r->refresh()->user;
    }

    // ---- asking ------------------------------------------------------

    public function test_options_are_public(): void
    {
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('niches.0.name', 'Food')->assertJsonPath('max_niches', 4);
    }

    public function test_a_creator_asks_with_name_email_city_handles_and_niches(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202)->assertJsonPath('status', 'received');

        $r = MembershipRequest::query()->sole();
        $this->assertSame('pending', $r->status);
        $this->assertSame('creator', $r->type);
        // The username they start with comes from their first handle.
        $this->assertSame('elena-v', $r->handle);
        $this->assertSame('elena.v', $r->details['socials'][0]['username']);
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_form_is_validated(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => []]))->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/join', $this->creatorForm(['niche_ids' => []]))->assertStatus(422)->assertJsonValidationErrors('niche_ids');
        $this->postJson('/api/v1/join', $this->creatorForm(['city' => '']))->assertStatus(422)->assertJsonValidationErrors('city');
        $this->postJson('/api/v1/join', $this->creatorForm(['type' => 'brand']))->assertStatus(422)->assertJsonValidationErrors('type');
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    public function test_existing_emails_are_not_revealed_and_one_request_stays_open(): void
    {
        $existing = $this->makeUser('influencer', ['email' => 'someone@members.test']);
        $this->postJson('/api/v1/join', $this->creatorForm(['email' => $existing->email]))->assertStatus(202);
        $this->assertSame(0, MembershipRequest::query()->count());

        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);
        $this->assertSame(1, MembershipRequest::query()->count());
    }

    public function test_a_taken_username_gets_a_suffix(): void
    {
        $this->makeUser('influencer', ['username' => 'elena-v']);
        $this->assertSame('elena-v-2', $this->request()->handle);
    }

    public function test_requests_are_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/join', $this->creatorForm(['email' => "c$i@studio.test"]))->assertStatus(202);
        }

        $this->postJson('/api/v1/join', $this->creatorForm(['email' => 'c9@studio.test']))->assertStatus(429);
    }

    // ---- review ------------------------------------------------------

    public function test_only_admins_see_the_queue(): void
    {
        $r = $this->request();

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
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk()->assertSee('elena.v')->assertDontSee('12,400')->assertSee('Food');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}/proof")->assertOk();
        $this->actingAs($this->makeUser('influencer'))->get("/admin/membership/{$r->id}/proof")->assertNotFound();
    }

    public function test_declining_and_waitlisting_email_the_applicant_and_close_the_review(): void
    {
        $r = $this->request();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/waitlist", ['reason' => 'We are admitting new members in small groups.'])->assertSessionHas('admin_success');
        $this->assertSame('waitlisted', $r->fresh()->status);
        Mail::assertSent(MembershipDecision::class, fn ($m) => $m->hasTo('elena@studio.test'));

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'Not the right fit.'])->assertSessionHas('admin_success');
        $this->assertSame('declined', $r->fresh()->status);

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/approve")->assertSessionHas('admin_error');
        $this->assertSame('declined', $r->fresh()->status);

        // A declined applicant may ask again.
        auth()->forgetGuards();
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202);
        $this->assertSame(2, MembershipRequest::query()->count());
    }

    // ---- approval and the card -----------------------------------------

    public function test_approval_opens_the_account_and_emails_the_card_number(): void
    {
        $r = $this->request();
        $user = $this->approve($r);

        $this->assertSame('elena@studio.test', $user->email);
        $this->assertSame('elena-v', $user->username);
        $this->assertSame(2, (int) $user->account_status);
        $this->assertNull($user->card_activated_at);
        $this->assertTrue(User::isCardNumber((string) $user->card_number));
        $profile = $user->influencerProfile;
        $this->assertSame('1995-03-14', $profile->born_on->toDateString());
        // Brands find them only after the first setup.
        $this->assertNull($profile->profile_completed_at);
        // A typed follower number never counts: the handle starts at 0 until crawled.
        $this->assertSame('elena.v', $profile->socials()->value('username'));
        $this->assertSame(0, (int) $profile->socials()->max('following_count'));
        $this->assertSame([$this->niche->id], $profile->niches()->pluck('content_niche_id')->all());
        $this->assertNotNull($r->accepted_at);

        Mail::assertSent(MembershipWelcome::class, function (MembershipWelcome $m) use ($user) {
            $html = $m->render();
            $number = substr($user->card_number, 0, 4).' '.substr($user->card_number, 4);

            return $m->hasTo('elena@studio.test') && str_contains($html, $number) && str_contains($html, 'Activate your card') && str_contains($html, '/activate/'.$user->card_number);
        });
    }

    /** Our yes is a warm one: the app welcomes them once, before the first setup (user decision 2026-12-30). */
    public function test_an_approved_member_is_welcomed_once(): void
    {
        $user = $this->approve($this->request());
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')->assertOk()->assertJsonPath('welcome', true)->assertJsonPath('setup.0', 'password');
        $this->postJson('/api/v1/me/welcomed')->assertOk()->assertJsonPath('welcome', false)->assertJsonPath('setup.0', 'password');
        $this->assertNull($user->refresh()->greet_at);

        // Approved by hand in the admin: the same. Whoever is a member already is not greeted again.
        $admin = $this->makeUser('admin', ['admin_role' => 'owner']);
        $status = fn (int $to) => $this->actingAs($admin)->post("/admin/users/{$user->code}/status", ['account_status' => $to])->assertRedirect();
        $status(2);
        $this->assertNull($user->refresh()->greet_at);
        $status(1);
        $status(2);
        $this->assertNotNull($user->refresh()->greet_at);
    }

    public function test_the_card_number_alone_activates_the_account_once(): void
    {
        $user = $this->approve($this->request());
        $number = (string) $user->card_number;

        $this->postJson('/api/v1/auth/activate', ['card_number' => '1111 1110'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_card');

        $this->postJson('/api/v1/auth/activate', ['card_number' => substr($number, 0, 4).' '.substr($number, 4), 'device_name' => 'iPhone'])
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonStructure(['token']);
        $this->assertNotNull($user->refresh()->card_activated_at);

        // Once only: after that, the email code.
        $this->postJson('/api/v1/auth/activate', ['card_number' => $number])->assertStatus(422);
    }

    public function test_the_welcome_button_opens_the_app_on_a_phone_and_the_website_elsewhere(): void
    {
        config(['services.ios.url_schemes' => 'com.example.members.preview,com.example.members']);
        $user = $this->approve($this->request());

        Mail::assertSent(MembershipWelcome::class, fn ($m) => str_contains($m->render(), '/activate/'.$user->card_number.'?app=com.example.members.preview'));
    }

    public function test_a_card_that_was_opened_no_longer_activates(): void
    {
        $user = $this->approve($this->request());
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/card')->assertOk();
        auth()->forgetGuards();

        $this->postJson('/api/v1/auth/activate', ['card_number' => (string) $user->card_number])->assertStatus(422);
    }

    public function test_a_card_activates_for_thirty_days_after_the_welcome(): void
    {
        $r = $this->request();
        $user = $this->approve($r);
        $r->forceFill(['invited_at' => now()->subDays(31)])->save();
        $this->postJson('/api/v1/auth/activate', ['card_number' => (string) $user->card_number])->assertStatus(422);

        // Sending the welcome again opens a new window.
        $this->actingAs($this->makeUser('admin'))->post("/admin/membership/{$r->id}/resend")->assertSessionHas('admin_success');
        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/activate', ['card_number' => (string) $user->card_number])->assertOk();
    }

    public function test_wrong_numbers_pause_activation_from_that_address(): void
    {
        $user = $this->approve($this->request());
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/activate', ['card_number' => '2222333'.$i]);
        }
        $this->postJson('/api/v1/auth/activate', ['card_number' => (string) $user->card_number])->assertStatus(422);
        $this->assertNull($user->refresh()->card_activated_at);
    }

    public function test_resending_the_welcome_until_the_card_is_used(): void
    {
        $r = $this->request();
        $user = $this->approve($r);
        Mail::fake();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/resend")->assertSessionHas('admin_success');
        Mail::assertSent(MembershipWelcome::class, 1);

        $user->forceFill(['card_activated_at' => now()])->save();
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/resend")->assertSessionHas('admin_error');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk()->assertSee('Card activated');
    }

    public function test_an_older_brand_request_opens_a_brand_account_without_a_card(): void
    {
        config(['services.ios.url_schemes' => 'com.example.app']);
        $user = $this->approve($this->brandRequest());

        $this->assertSame('brand', $user->account_type);
        $this->assertSame('Maison Verde', $user->brandProfile->business_name);
        $this->assertSame('+37129001122', $user->brandProfile->contact_phone);
        Mail::assertSent(MembershipWelcome::class, fn ($m) => ! str_contains($m->render(), 'Card number') && str_contains($m->render(), '/open?to=/&amp;app='));
    }

    // ---- brands register themselves --------------------------------------

    public function test_a_brand_registers_with_an_emailed_code_and_starts_at_once(): void
    {
        $this->postJson('/api/v1/join/brand', ['business_name' => 'Maison Verde', 'name' => 'Laura Ozola', 'email' => 'Laura@Maison.test'])->assertStatus(202);
        $this->assertSame(0, User::query()->count());
        $code = null;
        Mail::assertSent(JoinCodeMail::class, function (JoinCodeMail $m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('laura@maison.test') && str_contains($m->render(), 'Confirm your email');
        });

        $this->postJson('/api/v1/join/brand/verify', ['email' => 'laura@maison.test', 'code' => '000000' === $code ? '111111' : '000000'])->assertStatus(422);
        $this->postJson('/api/v1/join/brand/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertOk()->assertJsonPath('user.account_type', 'brand');

        $user = User::query()->where('email', 'laura@maison.test')->sole();
        $this->assertTrue($user->isApproved());
        $this->assertSame('Maison Verde', $user->brandProfile->business_name);
        $this->assertSame('Laura Ozola', $user->brandProfile->contact_name);
        $this->assertNull($user->brandProfile->profile_completed_at);
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.id', $user->id);

        // The code works once.
        auth()->forgetGuards();
        $this->postJson('/api/v1/join/brand/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertStatus(422);
    }

    public function test_registering_with_a_members_email_sends_a_login_code_instead(): void
    {
        $member = $this->makeUser('influencer', ['email' => 'mia@members.test']);
        $this->postJson('/api/v1/join/brand', ['business_name' => 'Mia Cafe', 'name' => 'Mia', 'email' => 'mia@members.test'])->assertStatus(202);
        Mail::assertNotSent(JoinCodeMail::class);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });

        $this->postJson('/api/v1/join/brand/verify', ['email' => 'mia@members.test', 'code' => $code])->assertOk()->assertJsonPath('user.id', $member->id);
        $this->assertSame(1, User::query()->count());
    }

    public function test_five_wrong_codes_spend_a_brand_registration(): void
    {
        $this->postJson('/api/v1/join/brand', ['business_name' => 'Maison Verde', 'name' => 'Laura Ozola', 'email' => 'laura@maison.test']);
        $code = null;
        Mail::assertSent(JoinCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $wrong = $code === '123456' ? '654321' : '123456';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/join/brand/verify', ['email' => 'laura@maison.test', 'code' => $wrong])->assertStatus(422);
        }
        $this->postJson('/api/v1/join/brand/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertStatus(422);
        $this->assertSame(0, User::query()->count());
    }

    // ---- other -----------------------------------------------------------

    public function test_options_offer_every_platform_the_app_knows_once_each(): void
    {
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('platforms', \App\Http\Controllers\Api\V1\AccountController::PLATFORMS);
        // Two handles on one platform would fail when the account is created: refused up front.
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => [['platform' => 'x', 'username' => 'a'], ['platform' => 'x', 'username' => 'b']]]))->assertStatus(422);
    }

    public function test_an_older_request_with_a_platform_twice_can_still_join(): void
    {
        $r = $this->request();
        $r->forceFill(['details' => ['socials' => [['platform' => 'x', 'username' => 'a'], ['platform' => 'x', 'username' => 'b']], 'niche_ids' => [$this->niche->id, $this->niche->id]] + $r->details])->save();
        $this->assertNotNull($this->approve($r));
    }

    public function test_admin_declines_in_their_own_words_and_reconsiders(): void
    {
        $r = $this->request();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => '', 'own_reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'A template', 'own_reason' => 'We would love to see you next spring.'])->assertSessionHas('admin_success');
        $this->assertSame('We would love to see you next spring.', $r->refresh()->decision_reason);

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/reopen")->assertSessionHas('admin_success');
        $this->assertSame('pending', $r->refresh()->status);
        Mail::assertSentCount(1);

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
        $user = $this->approve(MembershipRequest::query()->sole());
        $this->assertSame('Latvia', $user->influencerProfile->locations()->with('location')->sole()->location->country);
    }
}
