<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EnvFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Renaming the app in Admin → Settings must not sign anyone out. */
class AdminSettingsSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_session_cookie_name_does_not_follow_app_name(): void
    {
        // The config is evaluated with whatever APP_NAME the server has; the cookie stays SESSION_COOKIE.
        $config = require base_path('config/session.php');
        $this->assertSame(env('SESSION_COOKIE', 'app-session'), $config['cookie']);    }

    public function test_saving_settings_keeps_the_admin_signed_in_and_shows_the_change(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "APP_NAME=OldName\nAPP_ENV=testing\nSESSION_DRIVER=array\n");
        $this->app->instance(EnvFileService::class, new EnvFileService($env));
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['APP_NAME' => 'Some Club', 'APP_ENV' => 'testing', 'SESSION_DRIVER' => 'array']])
            ->assertRedirect(route('admin.settings.index'))->assertSessionHas('admin_success');
        $this->assertStringContainsString('APP_NAME="Some Club"', file_get_contents($env));
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Some Club')->assertSee('signs every member out', false);

        @unlink($env);
        \Illuminate\Support\Facades\File::deleteDirectory($env.'-backups');
    }

    private function env(string $contents): string
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, $contents);
        $this->app->instance(EnvFileService::class, new EnvFileService($env));
        $this->beforeApplicationDestroyed(function () use ($env) {
            @unlink($env);
            \Illuminate\Support\Facades\File::deleteDirectory($env.'-backups');
        });

        return $env;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        return $admin;
    }

    public function test_a_save_touches_only_the_lines_that_changed(): void
    {
        $file = "APP_NAME=\"Some Club\"\n\n# Mail\nMAIL_PORT=587 # submission\nMAIL_FROM_NAME=\"\${APP_NAME}\"\nEMPTY=\nSECRET='a # b'\n";
        $env = $this->env($file);
        $service = app(EnvFileService::class);

        // An inline comment is not part of the value, a hash inside quotes is.
        $this->assertSame(['APP_NAME' => 'Some Club', 'MAIL_PORT' => '587', 'MAIL_FROM_NAME' => '${APP_NAME}', 'EMPTY' => '', 'SECRET' => 'a # b'], $service->values());

        $this->actingAs($this->admin())->post(route('admin.settings.update'), ['env' => $service->values()])->assertSessionHas('admin_success', 'Nothing changed.');
        $this->assertSame($file, file_get_contents($env));

        $this->post(route('admin.settings.update'), ['env' => ['MAIL_PORT' => '465'] + $service->values()])->assertSessionHasNoErrors();
        $this->assertSame(str_replace('MAIL_PORT=587 # submission', 'MAIL_PORT=465', $file), file_get_contents($env));
    }

    public function test_club_rules_are_editable_before_env_has_a_line_for_them(): void
    {
        $env = $this->env("APP_NAME=Club\nDESCRIPTION_MIN_LENGTH=20\nDESCRIPTION_MAX_LENGTH=300\n");
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Open registration')->assertSee('(default)');

        // A default stays unwritten; a change is written.
        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['MEMBERSHIP_OPEN_REGISTRATION' => 'false', 'MEMBERSHIP_INVITE_DAYS' => '14']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('MEMBERSHIP_OPEN_REGISTRATION=false', file_get_contents($env));
        $this->assertStringNotContainsString('MEMBERSHIP_INVITE_DAYS', file_get_contents($env));

        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['DESCRIPTION_MIN_LENGTH' => '400']])->assertSessionHasErrors('env.DESCRIPTION_MIN_LENGTH');
        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['MIN_FOLLOWER_THRESHOLD' => 'lots']])->assertSessionHasErrors('env.MIN_FOLLOWER_THRESHOLD');
        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['APP_NAME' => "Club\nAPP_DEBUG=true"]])->assertSessionHasErrors('env.APP_NAME');
        $this->assertStringNotContainsString('APP_DEBUG', file_get_contents($env));
    }

    public function test_backups_stay_with_their_file_and_a_fragment_is_neither_listed_nor_restored(): void
    {
        $live = glob(storage_path('app/env-backups/*'));
        $whole = "APP_NAME=Club\nAPP_KEY=base64:abc\nDB_DATABASE=club\n";
        $env = $this->env($whole);
        $service = app(EnvFileService::class);
        $service->write(['APP_NAME' => 'Other']);
        $this->assertSame($live, glob(storage_path('app/env-backups/*')), 'A test never writes into the live backups.');

        $this->assertCount(1, $service->backups());
        file_put_contents($env.'-backups/env-fragment.bak', "APP_NAME=Club\n");
        $this->assertCount(1, $service->backups());

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.settings.restore'), ['backup' => 'env-fragment.bak'])->assertSessionHas('admin_error');
        $this->assertStringContainsString('APP_NAME=Other', file_get_contents($env));
        $this->actingAs($admin)->post(route('admin.settings.restore'), ['backup' => $service->backups()[0]['name']])->assertSessionHas('admin_success');
        $this->assertSame($whole, file_get_contents($env));
    }
}
