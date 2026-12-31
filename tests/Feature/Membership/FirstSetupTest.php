<?php

namespace Tests\Feature\Membership;

use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\Setup;
use App\Mail\AdminNoticeMail;
use App\Mail\MembershipDecision;
use App\Mail\MembershipWelcome;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The first login asks for what a membership needs, one step at a time; a brand then waits for our answer (user decisions 2026-12-25). */
class FirstSetupTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function newcomer(string $type): User
    {
        $user = $this->makeUser($type, ['setup_done' => null, 'setup_completed_at' => null, 'terms_accepted_at' => null]);
        $type === 'influencer'
            ? InfluencerProfile::forceCreate(['user_id' => $user->id])
            : BrandProfile::forceCreate(['user_id' => $user->id, 'business_name' => 'Casa Verde']);

        return $user->fresh();
    }

    private function step(User $user, string $step): TestResponse
    {
        Sanctum::actingAs($user->fresh());

        return $this->postJson('/api/v1/me/setup', ['step' => $step]);
    }

    /** Chosen once, in the setup; after it only our team changes it (user decision 2026-12-26). */
    public function test_both_choose_their_username_in_the_setup_and_keep_it(): void
    {
        $this->makeUser('influencer', ['username' => 'mia-travels']);
        foreach (['influencer' => 'elena-in-riga', 'brand' => 'casa-verde-riga'] as $type => $wanted) {
            $user = $this->newcomer($type);
            $given = $user->username;
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/account')->assertOk()->assertJsonPath('username_open', true);

            $check = fn (string $q) => $this->getJson('/api/v1/account/username?q='.urlencode($q))->assertOk();
            $check($given)->assertJsonPath('problem', null);
            $check('@'.strtoupper(str_replace('-', '.', $wanted)))->assertExactJson(['username' => $wanted, 'problem' => null]);
            foreach (['Mia Travels' => 'This username is taken.', 'admin' => 'This username is taken.', 'support' => 'This username is taken.', (string) config('app.name') => 'This username is taken.',
                'ab' => 'Use at least 3 characters.', str_repeat('a', 31) => 'Use at most 30 characters.', 'élan' => 'Use letters, numbers and single hyphens.', 'a--b' => 'Use letters, numbers and single hyphens.', 'abc-' => 'Use letters, numbers and single hyphens.'] as $typed => $problem) {
                $check((string) $typed)->assertJsonPath('problem', $problem);
                $this->patchJson('/api/v1/account', ['username' => $typed])->assertStatus(422)->assertJsonPath('errors.username.0', $problem);
            }
            $this->patchJson('/api/v1/account', ['username' => ''])->assertStatus(422);
            $this->assertSame($given, $user->fresh()->username);

            $this->patchJson('/api/v1/account', ['username' => $wanted])->assertOk()->assertJsonPath('user.username', $wanted);
            $this->patchJson('/api/v1/account', ['username' => $wanted])->assertOk();

            $user->fresh()->forceFill(['setup_completed_at' => now()])->save();
            Sanctum::actingAs($user->fresh());
            $this->patchJson('/api/v1/account', ['username' => 'something-else'])->assertOk()->assertJsonPath('user.username', $wanted)->assertJsonPath('username_open', false);
        }
    }

    public function test_a_creator_fills_in_every_step_before_the_club_sees_them(): void
    {
        $user = $this->newcomer('influencer');
        $user->forceFill(['password_set_at' => null])->save();
        $profile = $user->influencerProfile;
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('setup', Setup::CREATOR)->assertJsonPath('declined', null);

        // A password first of all; iPhone builds from before that go on without one.
        $this->getJson('/api/v1/me', ['X-App-Version' => '0.17.2 (202)'])->assertJsonPath('setup.0', 'photo');
        $this->postJson('/api/v1/me/setup', ['step' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
        $this->postJson('/api/v1/me/setup', ['step' => 'password', 'password' => 'a-new-password', 'password_confirmation' => 'another'])->assertStatus(422);
        $this->postJson('/api/v1/me/setup', ['step' => 'password', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
            ->assertOk()->assertJsonPath('setup.0', 'photo')->assertJsonPath('setup_steps', Setup::CREATOR);
        $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));
        // They can go back to it: as it is, or another one (user decision 2026-12-31).
        Sanctum::actingAs($user->fresh());
        $this->postJson('/api/v1/me/setup', ['step' => 'password'])->assertOk()->assertJsonPath('setup.0', 'photo');
        $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));
        $this->postJson('/api/v1/me/setup', ['step' => 'password', 'password' => 'yet-another-one', 'password_confirmation' => 'yet-another-one'])->assertOk()->assertJsonPath('setup.0', 'photo');
        $this->assertTrue(Hash::check('yet-another-one', $user->fresh()->password));
        // Once the setup is done, changing it takes the old one.
        $finished = $user->fresh();
        $finished->forceFill(['setup_completed_at' => now()])->save();
        Sanctum::actingAs($finished);
        $this->postJson('/api/v1/me/setup', ['step' => 'password', 'password' => 'a-third-password', 'password_confirmation' => 'a-third-password']);
        $this->assertTrue(Hash::check('yet-another-one', $user->fresh()->password));
        $finished->forceFill(['setup_completed_at' => null])->save();
        Sanctum::actingAs($user->fresh());

        // Nothing is confirmed that isn't there, and a brand's step is not theirs.
        foreach (Setup::CREATOR as $step) {
            if (! in_array($step, ['password', 'name'], true)) {
                $this->step($user, $step)->assertStatus(422)->assertJsonValidationErrors('step');
            }
        }
        $this->step($user, 'location')->assertStatus(422);

        $profile->forceFill(['profile_image' => 'storage/influencers/a.webp'])->save();
        $this->step($user, 'photo')->assertOk()->assertJsonPath('setup', ['name', 'socials', 'birthday', 'phone']);
        $this->step($user, 'name')->assertStatus(422);
        $city = Location::query()->forceCreate(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'latitude' => 56.95, 'longitude' => 24.1, 'population' => 600000]);
        $profile->locations()->create(['location_id' => $city->id, 'sort_order' => 1]);
        $this->step($user, 'name')->assertOk();
        $profile->socials()->create(['platform' => 'instagram', 'username' => 'elena.v']);
        $this->step($user, 'socials')->assertOk()->assertJsonPath('setup', ['birthday', 'phone']);

        Sanctum::actingAs($user->fresh());
        $this->patchJson('/api/v1/account', ['born_on' => now()->subYears(18)->addDay()->toDateString()])->assertStatus(422)->assertJsonPath('errors.born_on.0', Setup::tooYoung());
        $this->patchJson('/api/v1/account', ['born_on' => '14.03.1995'])->assertStatus(422);
        $this->patchJson('/api/v1/account', ['born_on' => now()->subYears(18)->toDateString()])->assertOk();
        $this->step($user, 'birthday')->assertOk();
        // From here on only our team changes it, and the app no longer shows it.
        Sanctum::actingAs($user->fresh());
        $this->patchJson('/api/v1/account', ['born_on' => '1980-01-01'])->assertOk();
        $this->getJson('/api/v1/account')->assertJsonPath('born_on', null);
        $this->assertSame(now()->subYears(18)->toDateString(), $profile->fresh()->born_on->toDateString());

        $this->assertNull($profile->fresh()->profile_completed_at);
        $this->patchJson('/api/v1/account', ['phone' => '29001122'])->assertStatus(422)->assertJsonPath('errors.phone.0', 'Start with + and the country code.');
        $this->patchJson('/api/v1/account', ['phone' => '+371 29001122'])->assertOk()->assertJsonPath('phone', '+37129001122');
        $this->step($user, 'phone')->assertOk()->assertJsonPath('setup', []);

        $user->refresh();
        $this->assertNotNull($user->setup_completed_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $user->terms_version);
        $this->assertNotNull($profile->fresh()->profile_completed_at);

        // What the setup asked for is changed later, never emptied.
        Sanctum::actingAs($user->fresh());
        $this->patchJson('/api/v1/account', ['phone' => null])->assertStatus(422);
        $this->putJson('/api/v1/account/socials', ['socials' => []])->assertStatus(422);
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => 'elena.v']]])->assertOk();
    }

    public function test_a_brand_sets_itself_up_and_the_app_opens(): void
    {
        Mail::fake();
        $user = $this->newcomer('brand');
        $brand = $user->brandProfile;
        $brand->forceFill(['approved_at' => now()])->save();

        $brand->forceFill(['profile_image' => 'storage/brands/a.webp'])->save();
        $this->step($user, 'photo')->assertOk();
        $this->step($user, 'location')->assertStatus(422);
        $brand->locations()->create(['formatted_address' => 'Rua do Porto 12, Lisbon', 'city' => 'Lisbon', 'latitude' => 38.7, 'longitude' => -9.1]);
        $this->step($user, 'location')->assertOk();
        $this->step($user, 'contact')->assertStatus(422);
        Sanctum::actingAs($user->fresh());
        $this->patchJson('/api/v1/account', ['contact_name' => 'Rui Matos', 'contact_phone' => '+351 910000000'])->assertOk();
        $this->step($user, 'contact')->assertOk()->assertJsonPath('setup', [])->assertJsonPath('approved', true);
        // Our team has answered already: nothing more to look at.
        $this->assertSame(0, MembershipRequest::query()->count());
        Mail::assertNothingSent();
        $this->assertProfile($this->makeInfluencer()->user, $user, 200);
    }

    /** Set up before anybody looked at it (a second brand of the same person): under review from the last step on. */
    public function test_a_brand_nobody_has_looked_at_is_under_review_after_its_setup(): void
    {
        Mail::fake();
        $admin = $this->makeUser('admin', ['account_status' => 1, 'admin_role' => 'owner', 'email' => 'owner@example.test']);
        $user = $this->newcomer('brand');
        $brand = $user->brandProfile;
        $brand->forceFill(['profile_image' => 'storage/brands/a.webp', 'contact_name' => 'Rui Matos', 'contact_phone' => '+351910000000'])->save();
        $brand->locations()->create(['formatted_address' => 'Rua do Porto 12, Lisbon', 'city' => 'Lisbon', 'latitude' => 38.7, 'longitude' => -9.1]);
        foreach (Setup::BRAND as $step) {
            $last = $this->step($user, $step)->assertOk();
        }
        $last->assertJsonPath('approved', false)->assertJsonPath('setup', []);

        $request = MembershipRequest::query()->sole();
        $this->assertSame(['brand', $user->id, 'Casa Verde', 'Lisbon'], [$request->type, $request->user_id, $request->business_name, $request->details['city']]);
        Mail::assertSent(AdminNoticeMail::class, fn ($m) => $m->hasTo($admin->email) && str_contains($m->render(), 'Rua do Porto 12'));

        // Nobody sees it before our answer.
        $creator = $this->makeInfluencer()->user;
        $this->assertProfile($creator, $user, 403);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->get(route('admin.membership.show', $request))->assertOk()->assertSee('Casa Verde')->assertSee('@'.$user->username);
        $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('waits for your approval');
        $this->actingAs($admin)->post(route('admin.membership.approve', $request))->assertSessionHas('admin_success');

        $this->assertTrue($brand->fresh()->isApproved());
        Mail::assertSent(MembershipWelcome::class, fn ($m) => $m->hasTo($user->email) && str_contains($m->render(), 'You can publish invitations') && str_contains($m->render(), '/invitations/new'));
        $this->assertSame('Your brand is approved', AppNotification::query()->where('user_id', $user->id)->value('title'));
        $this->assertProfile($creator, $user, 200);
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/me')->assertJsonPath('approved', true)->assertJsonPath('welcome', true);
    }

    public function test_a_declined_brand_sees_why_can_write_to_us_and_be_reconsidered(): void
    {
        Mail::fake();
        $admin = $this->makeUser('admin', ['account_status' => 1, 'admin_role' => 'owner']);
        $user = $this->newcomer('brand');
        $user->brandProfile->forceFill(['profile_image' => 'x.webp', 'contact_name' => 'Rui', 'contact_phone' => '+351910000000'])->save();
        $user->brandProfile->locations()->create(['formatted_address' => 'Rua 1', 'latitude' => 38.7, 'longitude' => -9.1]);
        foreach (Setup::BRAND as $step) {
            $this->step($user, $step)->assertOk();
        }
        $request = MembershipRequest::query()->sole();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.membership.decline', $request), ['reason' => config('membership.decline_reasons.business')])->assertSessionHas('admin_success');
        Mail::assertSent(MembershipDecision::class, fn ($m) => $m->hasTo($user->email) && str_contains($m->render(), 'apply again from'));
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('declined', config('membership.decline_reasons.business'));
        $this->postJson('/api/v1/support/suspended', ['message' => 'Here is our registration.'])->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.membership.reopen', $request))->assertSessionHas('admin_success');
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/me')->assertJsonPath('declined', null)->assertJsonPath('approved', false);
    }

    public function test_a_photo_our_team_removed_is_asked_for_again(): void
    {
        $user = $this->makeInfluencer()->user;
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertJsonPath('setup', []);
        $user->influencerProfile->forceFill(['profile_image' => null])->save();
        Setup::reopen($user, 'photo');

        $this->step($user, 'photo')->assertStatus(422);
        $user->influencerProfile->forceFill(['profile_image' => 'storage/influencers/b.webp'])->save();
        $this->step($user, 'photo')->assertOk()->assertJsonPath('setup', []);
    }

    public function test_someone_under_eighteen_cannot_apply(): void
    {
        $this->postJson('/api/v1/join', ['name' => 'Kid', 'email' => 'kid@example.test', 'city' => 'Riga', 'born_on' => now()->subYears(17)->toDateString(), 'socials' => [['platform' => 'instagram', 'username' => 'kid']], 'niche_ids' => []])
            ->assertStatus(422)->assertJsonPath('errors.born_on.0', Setup::tooYoung());
    }

    private function assertProfile(User $viewer, User $of, int $status): void
    {
        Sanctum::actingAs($viewer->fresh());
        $this->getJson('/api/v1/profiles/'.$of->username)->assertStatus($status);
    }
}
