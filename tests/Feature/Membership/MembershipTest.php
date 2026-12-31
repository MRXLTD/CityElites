<?php

namespace Tests\Feature\Membership;

use App\Mail\AdminNoticeMail;
use App\Models\AppNotification;
use App\Domain\Billing\Plans;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\MembershipService;
use App\Domain\Membership\Setup;
use App\Http\Controllers\Api\V1\AccountController;
use App\Mail\AskAgainMail;
use App\Mail\JoinCodeMail;
use App\Mail\LoginCodeMail;
use App\Mail\MembershipDecision;
use App\Mail\MembershipWelcome;
use App\Models\ContentNiche;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private ContentNiche $niche;

    private Location $riga;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Mail::fake();
        Storage::fake('local');
        RateLimiter::clear('join:127.0.0.1');
        $this->riga = Location::forceCreate(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'population' => 600000, 'latitude' => 56.95, 'longitude' => 24.1, 'provider' => 'test', 'external_id' => 'riga']);
        $this->niche = ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]);
    }

    private function creatorForm(array $o = []): array
    {
        return array_merge([
            'email' => 'elena@studio.test',
            'name' => 'Elena Vasiljeva',
            'city_id' => $this->riga->id,
            'born_on' => '1995-03-14',
            'socials' => [['platform' => 'instagram', 'username' => '@Elena.V', 'followers' => 12400], ['platform' => 'tiktok', 'username' => 'elena']], // a typed number is ignored
            'languages' => ['lv', 'en'],
            'niche_ids' => [$this->niche->id],
        ], $o);
    }

    private function brandForm(array $o = []): array
    {
        return $o + ['email' => 'Laura@Maison.test', 'name' => 'Laura Ozola', 'business_name' => 'Maison Verde', 'city_id' => $this->riga->id, 'socials' => [['platform' => 'instagram', 'username' => '@MaisonVerde']]];
    }

    /** An older brand request, from before brands registered themselves. */
    private function brandRequest(): MembershipRequest
    {
        return MembershipRequest::query()->create([
            'type' => 'brand', 'email' => 'laura@maison.test', 'name' => 'Laura Ozola', 'business_name' => 'Maison Verde',
            'details' => ['city' => 'Riga', 'why' => 'Fine dining.', 'phone' => '+37129001122'],
        ]);
    }

    private function request(array $o = []): MembershipRequest
    {
        $this->confirm($this->creatorForm($o));

        return MembershipRequest::query()->latest('id')->firstOrFail();
    }

    /** Sends the form and enters the emailed code. */
    private function confirm(array $form, string $path = ''): User
    {
        Mail::fake();
        $this->postJson('/api/v1/join'.$path, $form)->assertStatus(202)->assertJsonPath('status', 'sent');
        $code = null;
        Mail::assertSent(JoinCodeMail::class, function (JoinCodeMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $id = $this->postJson('/api/v1/join/verify', ['email' => $form['email'], 'code' => $code])->assertOk()->json('user.id');
        auth()->forgetGuards();

        return User::query()->findOrFail($id);
    }

    /** What somebody says when they ask to join is kept, and never asked again (user decision 2026-12-31). */
    public function test_the_first_setup_asks_for_nothing_that_was_said_before(): void
    {
        $user = $this->approve($this->request());
        $user->forceFill(['greet_at' => null])->save();
        $me = fn () => $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/me')->assertOk();
        $me()->assertJsonPath('setup', ['password', 'photo', 'name', 'phone'])->assertJsonPath('setup_steps', ['password', 'photo', 'name', 'phone'])
            ->assertJsonPath('setup_told', ['name', 'city'])->assertJsonPath('languages_missing', false);

        $user->influencerProfile->forceFill(['profile_image' => 'storage/influencers/a.webp', 'phone' => '+37120000000'])->save();
        foreach ([['step' => 'password', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'], ['step' => 'photo'], ['step' => 'name'], ['step' => 'phone']] as $step) {
            $this->actingAs($user->fresh(), 'sanctum')->postJson('/api/v1/me/setup', $step)->assertOk();
        }
        $me()->assertJsonPath('setup', [])->assertJsonPath('languages_missing', false);
        $this->assertNotNull($user->fresh()->setup_completed_at);

        // All of it is in their profile, and what the setup used to ask can't be taken away.
        $profile = $user->fresh()->influencerProfile;
        $this->assertSame(['Elena Vasiljeva', '1995-03-14', ['lv', 'en'], [$this->riga->id], [$this->niche->id], ['elena', 'elena.v']], [
            $user->fresh()->name, $profile->born_on->toDateString(), $profile->languages, $profile->locations()->pluck('location_id')->all(),
            $profile->niches()->pluck('content_niche_id')->all(), $profile->socials()->orderBy('username')->pluck('username')->all(),
        ]);
        $this->assertEqualsCanonicalizing(Setup::CREATOR, $user->fresh()->setup_done);

        // A brand said its name when it registered.
        $laura = $this->confirm($this->brandForm(), '/brand');
        $this->actingAs($laura, 'sanctum')->getJson('/api/v1/me')->assertJsonPath('setup_told', ['contact_name']);
    }

    /** Asks for a code with the email alone and types it in; what `/me` says to whoever comes in. */
    private function comeIn(User $user, bool $app): array
    {
        $this->travel(1)->minutes();
        $this->flushHeaders();
        $this->flushSession();
        auth()->forgetGuards();
        RateLimiter::clear('login-start-m:127.0.0.1');
        Mail::fake();
        $chosen = $this->postJson('/api/v1/auth/start', ['email' => $user->email])->assertOk()->json('password');
        if ($chosen) {
            $this->postJson('/api/v1/auth/login-code', ['email' => $user->email])->assertStatus(202);
        }
        $code = Mail::sent(LoginCodeMail::class, fn (LoginCodeMail $m) => $m->hasTo($user->email))->sole()->code;
        $answer = $this->postJson('/api/v1/auth/login-code/verify', ['email' => $user->email, 'code' => $code] + ($app ? ['device_name' => 'iPhone'] : []), $app ? ['X-App-Version' => '0.22.0'] : [])
            ->assertOk()->json();
        auth()->forgetGuards();
        if ($app) {
            $this->withToken($answer['token'])->withHeader('X-App-Version', '0.22.0');
        }
        $me = $this->getJson('/api/v1/me')->assertOk()->json();
        $this->assertSame($user->code, $me['code']);

        return $me + ['app' => fn (string $path) => $this->getJson('/api/v1/'.$path)];
    }

    /**
     * Everybody with an account gets a code and is let in, also whoever may use nothing: they
     * land on the one page that says why (user decision 2026-12-31).
     */
    #[DataProvider('bothWays')]
    public function test_everybody_with_an_account_gets_a_code_and_lands_on_their_page(bool $app): void
    {
        $refused = fn (array $me, string $why) => $me['app']('invitations')->assertForbidden()->assertJsonPath('error.code', $why);

        // Under review: the account is there from the emailed code on, with no password yet.
        $request = $this->request();
        $elena = $request->user;
        $me = $this->comeIn($elena, $app);
        $this->assertFalse($me['approved']);
        $this->assertNull($me['declined']);
        $refused($me, 'membership_pending');

        // Declined: the page with the reason.
        app(MembershipService::class)->decline($request, $this->makeUser('admin'), 'fit');
        $me = $this->comeIn($elena, $app);
        $this->assertNotNull($me['declined']);
        $refused($me, 'membership_pending');

        // A brand waits just the same.
        $laura = $this->confirm($this->brandForm(), '/brand');
        $me = $this->comeIn($laura, $app);
        $this->assertFalse($me['approved']);
        $this->assertSame([], $me['setup']);
        $refused($me, 'membership_pending');
        app(MembershipService::class)->decline($laura->membershipRequest(), $this->makeUser('admin'), 'fit');
        $this->assertNotNull($this->comeIn($laura, $app)['declined']);

        // Suspended, with a password and without one, creator and brand, approved or not.
        foreach ([$this->makeInfluencer()->user, $this->makeBrand()->user, $elena] as $user) {
            foreach ([now(), null] as $password) {
                $user->forceFill(['suspended_at' => now(), 'password_set_at' => $password])->save();
                $me = $this->comeIn($user, $app);
                $this->assertTrue($me['suspended']);
                $refused($me, 'account_suspended');
            }
        }

        // Paused: logging in is what ends it, and they are welcomed back.
        $leo = $this->makeInfluencer()->user;
        $leo->forceFill(['paused_at' => now()->subWeek()])->save();
        $me = $this->comeIn($leo, $app);
        $this->assertTrue($me['welcome_back']);
        $me['app']('invitations')->assertOk();
    }

    public static function bothWays(): array
    {
        return ['on the website' => [false], 'in the iPhone app' => [true]];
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

    public function test_a_creator_asks_confirms_the_email_and_waits_under_review(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm())->assertStatus(202)->assertJsonPath('status', 'sent');
        $this->assertSame([0, 0], [User::query()->count(), MembershipRequest::query()->count()]);
        $this->travel(1)->minutes();

        $r = $this->request();
        $this->assertSame(['pending', 'creator', 'elena-v', 'elena.v', 'Riga, Latvia', ['lv', 'en']], [$r->status, $r->type, $r->handle, $r->details['socials'][0]['username'], $r->details['city'], $r->details['languages']]);
        $user = $r->user;
        $this->assertFalse($user->isApproved());
        // Signed in, they see that they are under review; the app and their profile stay shut.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')->assertOk()->assertJsonPath('approved', false)->assertJsonPath('declined', null)->assertJsonPath('setup', []);
        $this->getJson('/api/v1/invitations')->assertForbidden()->assertJsonPath('error.code', 'membership_pending');
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/v1/profiles/elena-v')->assertForbidden()->assertJsonPath('error.code', 'profile_unavailable');
    }

    public function test_the_countries_and_their_cities(): void
    {
        $lisbon = Location::forceCreate(['name' => 'Lisbon', 'country' => 'Portugal', 'country_code' => 'PT', 'population' => 500000, 'latitude' => 38.7, 'longitude' => -9.1, 'provider' => 'test', 'external_id' => 'lisbon']);
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('countries', [['code' => 'LV', 'name' => 'Latvia']])->assertJsonPath('min_platforms', 2)->assertJsonPath('min_platforms_brand', 1);
        $this->getJson('/api/v1/join/cities?country=LV')->assertOk()->assertJsonPath('data.0.id', $this->riga->id);
        $this->getJson('/api/v1/join/cities?country=PT&q=li')->assertOk()->assertJsonPath('data', []);
        $this->postJson('/api/v1/join', $this->creatorForm(['city_id' => $lisbon->id]))->assertJsonValidationErrors('city_id');

        config(['membership.countries' => 'PT, LV']);
        $this->getJson('/api/v1/join/options')->assertJsonPath('countries.0.code', 'PT')->assertJsonPath('countries.1.code', 'LV');
        $this->postJson('/api/v1/join', $this->creatorForm(['city_id' => $lisbon->id]))->assertStatus(202);
    }

    public function test_the_form_is_validated(): void
    {
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => []]))->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/join', $this->creatorForm(['socials' => [['platform' => 'x', 'username' => 'a']]]))->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/join', $this->creatorForm(['languages' => []]))->assertStatus(422)->assertJsonValidationErrors('languages');
        $this->postJson('/api/v1/join', $this->creatorForm(['niche_ids' => []]))->assertStatus(422)->assertJsonValidationErrors('niche_ids');
        $this->postJson('/api/v1/join', $this->creatorForm(['city_id' => null]))->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    public function test_existing_emails_are_not_revealed(): void
    {
        $existing = $this->makeUser('influencer', ['email' => 'someone@members.test']);
        $this->postJson('/api/v1/join', $this->creatorForm(['email' => $existing->email]))->assertStatus(202)->assertJsonPath('status', 'sent');
        Mail::assertSent(LoginCodeMail::class);
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    /** Who asked before accounts came with the request keeps their place. */
    public function test_an_older_request_without_an_account_is_taken_over(): void
    {
        $old = MembershipRequest::query()->create(['type' => 'creator', 'email' => 'elena@studio.test', 'name' => 'Elena', 'handle' => 'elena', 'details' => ['city' => 'Riga', 'socials' => [['platform' => 'x', 'username' => 'e']], 'niche_ids' => [$this->niche->id]]]);
        $this->assertTrue($this->request()->is($old));
        $this->assertNotNull($old->refresh()->user_id);
    }

    public function test_a_taken_username_gets_a_suffix(): void
    {
        $this->makeUser('influencer', ['username' => 'elena-v']);
        $this->assertSame('elena-v-2', $this->request()->handle);
    }

    public function test_requests_are_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/join', $this->creatorForm(['email' => "c$i@studio.test"]))->assertStatus(202);
        }

        $this->postJson('/api/v1/join', $this->creatorForm(['email' => 'c99@studio.test']))->assertStatus(429);
    }

    // ---- review ------------------------------------------------------

    public function test_only_admins_see_the_queue(): void
    {
        $r = $this->request();

        $this->actingAs($this->makeUser('brand'))->get('/admin/membership')->assertRedirect('/admin');
        $this->actingAs($this->makeUser('influencer'))->post("/admin/membership/{$r->id}/approve")->assertRedirect('/admin');
        $this->assertSame('pending', $r->fresh()->status);
    }

    public function test_the_queue_shows_evidence_and_the_private_proof_only_to_admins(): void
    {
        $r = $this->request();
        $r->forceFill(['proof_path' => UploadedFile::fake()->image('stats.png')->store('membership-proofs', 'local')])->save(); // from before 0.21
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin/membership')->assertOk()->assertSee('Elena Vasiljeva');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk()->assertSee('elena.v')->assertDontSee('12,400')->assertSee('Food');
        $this->actingAs($admin)->get("/admin/membership/{$r->id}/proof")->assertOk();
        $this->actingAs($this->makeUser('influencer'))->get("/admin/membership/{$r->id}/proof")->assertRedirect('/admin');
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

    }

    public function test_a_declined_creator_may_ask_again_from_the_date_the_page_names(): void
    {
        $r = $this->request();
        $user = $r->user;
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'Not the right fit.']);
        $day = now()->addMonthsNoOverflow(3)->format('d.m.Y');
        Mail::assertSent(MembershipDecision::class, fn ($m) => str_contains($m->render(), 'apply again from '.$day));
        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertSee('They may ask again from '.$day);

        auth()->forgetGuards();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')->assertJsonPath('declined', 'Not the right fit.')->assertJsonPath('ask_again_at', $r->refresh()->ask_again_at->toIso8601String());
        $this->postJson('/api/v1/support/suspended', ['message' => 'Could you look at it once more, please?'])->assertStatus(202);
        $again = array_diff_key($this->creatorForm(['name' => 'Elena V', 'languages' => ['et'], 'socials' => [['platform' => 'youtube', 'username' => 'elenav'], ['platform' => 'x', 'username' => 'elenav']]]), ['email' => 1]);
        $this->postJson('/api/v1/me/request', $again)->assertStatus(422)->assertJsonPath('error.code', 'too_soon');

        $this->travelTo(now()->addMonthsNoOverflow(3)->addDay()->setTime(12, 0));
        $this->getJson('/api/v1/me')->assertJsonPath('ask_again_at', null)->assertJsonPath('declined', 'Not the right fit.');
        $this->getJson('/api/v1/me/request')->assertOk()->assertJsonPath('name', 'Elena Vasiljeva')->assertJsonPath('city.country_code', 'LV')->assertJsonPath('languages', ['lv', 'en'])->assertJsonPath('socials.0.username', 'elena.v');
        $this->postJson('/api/v1/me/request', $again)->assertOk()->assertJsonPath('declined', null)->assertJsonPath('approved', false);
        $next = $user->membershipRequest();
        $this->assertSame(['pending', 'Elena V'], [$next->status, $next->name]);
        $this->assertSame(['x', 'youtube'], $user->influencerProfile->socials()->orderBy('platform')->pluck('platform')->all());

        auth()->forgetGuards();
        $this->assertTrue($this->approve($next)->is($user));
        $this->assertTrue($user->refresh()->isApproved());
    }

    /** Once, on that day, by day where they are; not when they have asked again already. */
    public function test_declined_applicants_hear_once_that_they_are_welcome_to_apply_again(): void
    {
        $admin = $this->makeUser('admin');
        [$waits, $asked] = [$this->request(), $this->request(['email' => 'anna@studio.test'])];
        $older = $this->brandRequest(); // without an account
        foreach ([$waits, $asked, $older] as $r) {
            $this->actingAs($admin)->post("/admin/membership/{$r->id}/decline", ['reason' => 'Not the right fit.']);
        }
        config(['mail.reserved_addresses' => true]);
        $told = fn () => tap(null, function () {
            Mail::fake();
            $this->artisan('membership:ask-again');
        });
        $told();
        Mail::assertNothingSent();

        $this->travelTo(now()->addMonthsNoOverflow(3)->addDay()->setTime(22, 0)); // midnight in Riga
        app(MembershipService::class)->askAgain($asked->user, array_diff_key($this->creatorForm(), ['email' => 1]));
        $told();
        Mail::assertNothingSent();

        $this->travelTo(now()->addDay()->setTime(10, 0));
        $told();
        Mail::assertSentCount(2);
        Mail::assertSent(AskAgainMail::class, fn ($m) => $m->hasTo('elena@studio.test') && str_contains($m->render(), 'Apply again'));
        Mail::assertSent(AskAgainMail::class, fn ($m) => $m->hasTo('laura@maison.test') && str_contains($m->render(), '/join/brand'));
        $told();
        Mail::assertNothingSent();
        $this->actingAs($admin)->get("/admin/membership/{$waits->id}")->assertSee('Told that they are welcome to apply again');
    }

    /** The same form as the first time, looked over (user decision 2026-12-31). */
    public function test_a_declined_brand_asks_again_with_its_form(): void
    {
        $user = $this->confirm($this->brandForm(), '/brand');
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post('/admin/membership/'.$user->membershipRequest()->id.'/decline', ['reason' => 'Not the right fit.']);
        auth()->forgetGuards();
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/me')->assertJsonPath('declined', 'Not the right fit.');
        $this->postJson('/api/v1/me/request', $this->brandForm())->assertStatus(422);
        $this->travel(4)->months();
        $this->getJson('/api/v1/me/request')->assertOk()->assertJsonPath('name', 'Laura Ozola')->assertJsonPath('business_name', 'Maison Verde')
            ->assertJsonPath('city.id', $this->riga->id)->assertJsonPath('socials.0.username', 'maisonverde')->assertJsonPath('born_on', null)->assertJsonPath('niche_ids', []);
        $this->postJson('/api/v1/me/request', ['business_name' => 'Maison Verte', 'socials' => []] + $this->brandForm())->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/me/request', ['business_name' => 'Maison Verte'] + $this->brandForm())->assertOk()
            ->assertJsonPath('declined', null)->assertJsonPath('approved', false)->assertJsonPath('setup', []);
        $this->assertSame(['pending', 'Maison Verte'], [$user->membershipRequest()->status, $user->membershipRequest()->business_name]);
        $this->assertSame('Maison Verte', $user->brandProfile()->sole()->business_name);
        $this->assertSame(2, MembershipRequest::query()->count());
    }

    /** An iPhone build before 0.24.0 has no such form: it asks with what was said the last time. A brand from the old way in, which had set itself up, is not asked for any of it again. */
    public function test_a_declined_brand_on_an_older_build_asks_with_what_it_said(): void
    {
        $user = $this->makeBrand()->user;
        $user->forceFill(['setup_completed_at' => now(), 'setup_done' => ['password', 'photo', 'location', 'contact']])->save();
        $user->brandProfile->forceFill(['approved_at' => null])->save();
        app(MembershipService::class)->askForBrand($user);
        $this->assertFalse($user->fresh()->isApproved());
        $this->actingAs($this->makeUser('admin'))->post('/admin/membership/'.$user->membershipRequest()->id.'/decline', ['reason' => 'Not the right fit.']);
        auth()->forgetGuards();
        $this->travel(4)->months();
        $this->actingAs($user->fresh(), 'sanctum')->withHeader('X-App-Version', '0.23.0 (1)')->postJson('/api/v1/me/request')->assertOk()->assertJsonPath('declined', null)->assertJsonPath('approved', false);
        auth()->forgetGuards();
        $this->actingAs($this->makeUser('admin'))->post('/admin/membership/'.$user->membershipRequest()->id.'/approve')->assertSessionHas('admin_success');
        auth()->forgetGuards();
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/me')->assertJsonPath('welcome', true)->assertJsonPath('setup', []);
        $this->assertSame('Your brand is approved', AppNotification::query()->where('user_id', $user->id)->value('title'));
    }

    /** Approved from the member's own page: as from the queue. */
    public function test_the_status_on_a_members_page_answers_their_request(): void
    {
        $r = $this->request();
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'owner']))->post("/admin/users/{$r->user->code}/status", ['account_status' => 2])->assertSessionHas('admin_success');
        $this->assertSame('approved', $r->refresh()->status);
        Mail::assertSent(MembershipWelcome::class);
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

    // ---- brands join as creators do (user decision 2026-12-31) ----------

    public function test_a_brand_asks_waits_under_review_is_welcomed_and_sets_itself_up(): void
    {
        $this->postJson('/api/v1/join/brand', $this->brandForm(['socials' => []]))->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->postJson('/api/v1/join/brand', $this->brandForm())->assertStatus(202);
        $this->assertSame(0, User::query()->count());
        $code = null;
        Mail::assertSent(JoinCodeMail::class, function (JoinCodeMail $m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('laura@maison.test') && str_contains($m->render(), 'Confirm your email') && str_contains($m->render(), 'send us your request');
        });
        $admin = $this->makeUser('admin', ['admin_role' => 'owner', 'email' => 'owner@example.test']);

        $this->postJson('/api/v1/join/verify', ['email' => 'laura@maison.test', 'code' => $code === '000000' ? '111111' : '000000'])->assertStatus(422);
        $this->postJson('/api/v1/join/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertOk()
            ->assertJsonPath('user.account_type', 'brand')->assertJsonPath('user.approved', false)->assertJsonPath('user.setup', [])->assertJsonPath('user.welcome', false);

        // Under review: the account is there, the app is not.
        $user = User::query()->where('email', 'laura@maison.test')->sole();
        $this->assertSame(1, (int) $user->account_status);
        $brand = $user->brandProfile;
        $this->assertSame(['Maison Verde', 'Laura Ozola', $this->riga->id, [['platform' => 'instagram', 'username' => 'maisonverde']]], [$brand->business_name, $brand->contact_name, (int) $brand->city_id, $brand->socials]);
        $this->getJson('/api/v1/house/desk')->assertStatus(403)->assertJsonPath('error.code', 'membership_pending');
        $r = $user->membershipRequest();
        $this->assertSame(['brand', 'pending', 'Maison Verde', 'Riga, Latvia'], [$r->type, $r->status, $r->business_name, $r->details['city']]);
        Mail::assertSent(AdminNoticeMail::class, fn ($m) => $m->hasTo($admin->email) && str_contains($m->render(), '@maisonverde'));

        // The code works once.
        auth()->forgetGuards();
        $this->postJson('/api/v1/join/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertStatus(422);

        $this->actingAs($admin)->get("/admin/membership/{$r->id}")->assertOk()->assertSee('Maison Verde')->assertSee('instagram.com/maisonverde');
        $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('waits for your approval');
        $this->approve($r);

        // Let in: the free months begin, they are welcomed, and then set themselves up.
        $this->assertTrue($brand->fresh()->isApproved());
        $this->assertSame('welcome', Plans::of($brand->fresh())->source);
        Mail::assertSent(MembershipWelcome::class, fn ($m) => $m->hasTo('laura@maison.test') && ! str_contains($m->render(), 'Card number'));
        // Publishing comes after the setup: no notice says otherwise.
        $this->assertSame(0, AppNotification::query()->where('user_id', $user->id)->count());
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/me')->assertJsonPath('approved', true)->assertJsonPath('welcome', true)
            ->assertJsonPath('setup', ['password', 'photo', 'location', 'contact'])->assertJsonPath('setup_told', ['contact_name']);
        $this->postJson('/api/v1/me/welcomed')->assertOk()->assertJsonPath('welcome', false);
    }

    /** iPhone builds before 0.24.0 don't ask for them. */
    public function test_a_brand_on_an_older_build_may_leave_its_profiles_out(): void
    {
        $form = $this->brandForm();
        unset($form['socials']);
        $this->withHeader('X-App-Version', '0.23.0 (1)')->postJson('/api/v1/join/brand', $form)->assertStatus(202);
        $this->flushHeaders()->postJson('/api/v1/join/brand', ['email' => 'other@maison.test'] + $form)->assertStatus(422);
    }

    /** Spam, or they changed their mind: the account that waited goes along, as a creator's does. */
    public function test_deleting_a_brands_request_deletes_the_account_that_waited(): void
    {
        $user = $this->confirm($this->brandForm(), '/brand');
        $this->actingAs($this->makeUser('admin'))->delete('/admin/membership/'.$user->membershipRequest()->id)->assertSessionHas('admin_success');
        $this->assertModelMissing($user);
        $this->assertSame(0, MembershipRequest::query()->count());
    }

    public function test_registering_with_a_members_email_sends_a_login_code_instead(): void
    {
        $member = $this->makeUser('influencer', ['email' => 'mia@members.test']);
        $this->postJson('/api/v1/join/brand', $this->brandForm(['email' => 'mia@members.test']))->assertStatus(202);
        Mail::assertNotSent(JoinCodeMail::class);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });

        $this->postJson('/api/v1/join/verify', ['email' => 'mia@members.test', 'code' => $code])->assertOk()->assertJsonPath('user.id', $member->id);
        $this->assertSame(1, User::query()->count());
    }

    public function test_five_wrong_codes_spend_a_brand_registration(): void
    {
        $this->postJson('/api/v1/join/brand', $this->brandForm());
        $code = null;
        Mail::assertSent(JoinCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $wrong = $code === '123456' ? '654321' : '123456';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/join/verify', ['email' => 'laura@maison.test', 'code' => $wrong])->assertStatus(422);
        }
        $this->postJson('/api/v1/join/verify', ['email' => 'laura@maison.test', 'code' => $code])->assertStatus(422);
        $this->assertSame(0, User::query()->count());
    }

    // ---- other -----------------------------------------------------------

    public function test_options_offer_every_platform_the_app_knows_once_each(): void
    {
        $this->getJson('/api/v1/join/options')->assertOk()->assertJsonPath('platforms', AccountController::PLATFORMS);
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
        $this->assertNull($r->ask_again_at);
        Mail::assertSent(MembershipDecision::class, 1);

        $this->actingAs($admin)->post("/admin/membership/{$r->id}/note", ['admin_note' => 'Met at the fair'])->assertSessionHas('admin_success');
        $this->assertSame('Met at the fair', $r->refresh()->admin_note);
    }

    public function test_admin_deletes_a_request_with_its_screenshot(): void
    {
        $r = $this->request();
        $r->forceFill(['proof_path' => UploadedFile::fake()->image('stats.png')->store('membership-proofs', 'local')])->save();
        Storage::disk('local')->assertExists($r->proof_path);
        $this->actingAs($this->makeUser('admin'))->delete("/admin/membership/{$r->id}")->assertRedirect('/admin/membership');
        Storage::disk('local')->assertMissing($r->proof_path);
        // The account that only waited for it goes along.
        $this->assertSame([0, 0], [MembershipRequest::query()->count(), User::query()->where('account_type', 'influencer')->count()]);
    }
}
