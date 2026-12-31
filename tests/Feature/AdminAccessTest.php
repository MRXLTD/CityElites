<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SearchController;
use App\Models\AdminAction;
use App\Models\User;
use App\Support\AdminMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Who may do what in /admin, the second sign-in step, and the log of it all. */
class AdminAccessTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function admin(?string $role = null): User
    {
        return $this->makeUser('admin', ['admin_role' => $role, 'password' => bcrypt('correct horse')]);
    }

    // ---- log ----------------------------------------------------------

    public function test_every_change_is_logged_with_who_what_and_about_whom_but_no_secrets(): void
    {
        $admin = $this->admin();
        $user = $this->makeInfluencer()->user;
        $this->actingAs($admin)->patch(route('admin.users.update', $user), ['name' => 'New Name', 'username' => $user->username, 'email' => $user->email, 'password' => 'top secret pw'])->assertSessionHasNoErrors();

        $row = AdminAction::query()->sole();
        $this->assertSame([$admin->id, 'users.update', $user->code], [$row->admin_user_id, $row->action, $row->subject_code]);
        $this->assertSame('New Name', $row->details['values']['name']);
        $this->assertSame('(changed)', $row->details['values']['password']);
        $this->assertStringNotContainsString('top secret pw', json_encode($row->details));

        // Refused ones are not actions; reading is not either.
        $this->actingAs($admin)->post(route('admin.users.status', $user), ['account_status' => 9])->assertSessionHasErrors();
        $this->actingAs($admin)->get(route('admin.log.index'))->assertOk()->assertSee('Users update')->assertSee($user->code);
        $this->assertSame(1, AdminAction::query()->count());

        // The row outlives its subject and its admin.
        $code = $user->code;
        $this->actingAs($admin)->delete(route('admin.users.destroy', $user))->assertRedirect();
        $this->assertSame(2, AdminAction::query()->where('subject_code', $code)->count());
    }

    public function test_the_settings_log_names_keys_never_values(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "APP_NAME=Club\nMAIL_PASSWORD=old\n");
        $this->app->instance(\App\Services\EnvFileService::class, new \App\Services\EnvFileService($env));
        $this->actingAs($this->admin())->post(route('admin.settings.update'), ['env' => ['MAIL_PASSWORD' => 'hunter2']])->assertSessionHasNoErrors();
        $row = AdminAction::query()->sole();
        $this->assertSame(['MAIL_PASSWORD'], $row->details['settings']);
        $this->assertStringNotContainsString('hunter2', json_encode($row->details));
        @unlink($env);
        \Illuminate\Support\Facades\File::deleteDirectory($env.'-backups');
    }

    // ---- roles --------------------------------------------------------

    public function test_roles_limit_what_an_admin_can_do(): void
    {
        $user = $this->makeInfluencer()->user;
        $owner = $this->admin();
        $manager = $this->admin('manager');
        $support = $this->admin('support');

        $this->actingAs($manager)->get('/admin/settings')->assertForbidden();
        $this->actingAs($manager)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($manager)->get(route('admin.users.edit', $owner))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.users.edit', $manager))->assertOk();
        $this->actingAs($manager)->post(route('admin.users.role', $manager), ['admin_role' => 'owner'])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.users.suspend', $user))->assertSessionHas('admin_success');

        $this->actingAs($support)->get(route('admin.users.edit', $user))->assertOk();
        $this->actingAs($support)->post(route('admin.users.suspend', $user))->assertForbidden();
        $this->actingAs($support)->delete(route('admin.users.destroy', $user))->assertForbidden();
        $this->actingAs($support)->get('/admin/membership')->assertOk();
        $this->actingAs($support)->get('/admin')->assertOk()->assertDontSee('href="'.route('admin.settings.index').'"', false);

        $this->actingAs($owner)->get(route('admin.users.edit', $support))->assertOk()->assertSee('Save role');
        $this->actingAs($owner)->post(route('admin.users.role', $support), ['admin_role' => 'manager'])->assertSessionHas('admin_success');
        $this->assertSame('manager', $support->refresh()->adminRole());
    }

    /** The menu once lost its links and nothing noticed (2026-12-26): every entry has one, and each opens. */
    public function test_the_menu_leads_to_every_page(): void
    {
        $owner = $this->admin('owner');
        preg_match_all('/<a class="nav-link [^"]*" href="([^"]+)"/', (string) $this->actingAs($owner)->get('/admin')->assertOk()->getContent(), $links);
        $this->assertCount(15, $links[1]);
        foreach ($links[1] as $link) {
            $this->actingAs($owner)->get($link)->assertOk();
        }
        // The search knows every page by name, those in tabs and each setting too.
        $request = Request::create('/admin');
        $request->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.dashboard'));
        $pages = collect(SearchController::pages(AdminMenu::for($owner, $request), $owner));
        $this->assertSame([], array_diff(['Discounts', 'Log', 'Payments', 'Free months', 'Countries people can join from'], $pages->pluck('title')->all()));
        foreach ($pages->pluck('url')->map(fn (string $u) => strtok($u, '#'))->unique()->diff($links[1]) as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
        $support = $this->admin('support');
        $this->assertNotContains('Settings', collect(SearchController::pages(AdminMenu::for($support, $request), $support))->pluck('group')->all());
    }

    public function test_one_owner_always_remains(): void
    {
        $owner = $this->admin();
        $this->actingAs($owner)->post(route('admin.users.role', $owner), ['admin_role' => 'support'])->assertSessionHas('admin_error');
        $second = $this->admin('owner');
        $this->actingAs($owner)->post(route('admin.users.role', $owner), ['admin_role' => 'manager'])->assertSessionHas('admin_success');
        $this->actingAs($second)->post(route('admin.users.role', $second), ['admin_role' => 'manager'])->assertSessionHas('admin_error');
    }

    public function test_owners_create_admins_with_a_role(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), ['name' => 'Ana', 'email' => 'ana@club.test', 'username' => 'ana-club', 'password' => 'long enough', 'admin_role' => 'support'])->assertSessionHasNoErrors();
        $this->assertSame('support', User::query()->where('email', 'ana@club.test')->sole()->adminRole());
    }

    // ---- two-factor ---------------------------------------------------

    public function test_two_factor_is_set_up_asked_for_and_survives_a_lost_phone(): void
    {
        $admin = $this->admin();
        $totp = app(Google2FA::class);

        $this->actingAs($admin)->post(route('admin.security.enable'))->assertRedirect();
        $secret = session('admin_two_factor_setup');
        $this->actingAs($admin)->get(route('admin.security.index'))->assertOk()->assertSee('<svg', false);
        $this->assertFalse($admin->fresh()->hasTwoFactor(), 'Not on until a code proves the app has it.');
        $this->actingAs($admin)->post(route('admin.security.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post(route('admin.security.confirm'), ['code' => $totp->getCurrentOtp($secret)])->assertSessionHas('admin_success');
        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactor());
        $this->assertCount(8, $codes = $admin->two_factor_recovery_codes);
        $this->assertNotSame($secret, $admin->getRawOriginal('two_factor_secret'), 'Stored encrypted.');
        $this->actingAs($admin)->get('/admin')->assertOk();

        // A new sign-in: the password alone opens nothing.
        $this->flushSession();
        $this->actingAs($admin)->get('/admin/users')->assertRedirect(route('admin.two-factor.challenge'));
        $this->actingAs($admin)->post(route('admin.users.suspend', $this->makeInfluencer()->user))->assertRedirect(route('admin.two-factor.challenge'));
        $this->actingAs($admin)->post(route('admin.two-factor.verify'), ['code' => 'nope-nope'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post(route('admin.two-factor.verify'), ['code' => $codes[0]])->assertRedirect();
        $this->actingAs($admin)->get('/admin/users')->assertOk();

        // That recovery code is spent.
        $this->flushSession();
        $this->actingAs($admin->fresh())->post(route('admin.two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');

        // Five wrong codes, then a pause.
        foreach (range(1, 4) as $_) {
            $this->actingAs($admin->fresh())->post(route('admin.two-factor.verify'), ['code' => '111111']);
        }
        $this->actingAs($admin->fresh())->post(route('admin.two-factor.verify'), ['code' => $codes[1]])->assertSessionHasErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
    }

    public function test_an_owner_resets_a_colleagues_two_factor_and_turning_it_off_needs_the_password(): void
    {
        $colleague = $this->admin('manager');
        $colleague->forceFill(['two_factor_secret' => 'ABCDEFGHABCDEFGH', 'two_factor_recovery_codes' => ['a-b'], 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->admin('support'))->post(route('admin.users.two-factor.reset', $colleague))->assertForbidden();

        $this->actingAs($colleague)->withSession([\App\Http\Middleware\EnsureAdminAccess::SESSION_KEY => $colleague->id])->post(route('admin.security.disable'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->actingAs($this->admin())->post(route('admin.users.two-factor.reset', $colleague))->assertSessionHas('admin_success');
        $this->assertFalse($colleague->fresh()->hasTwoFactor());
    }
}
