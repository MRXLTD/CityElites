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
        // The config is evaluated with whatever APP_NAME the server has; the cookie stays fixed.
        $config = require base_path('config/session.php');
        $this->assertSame('city-elites-session', $config['cookie']);
    }

    public function test_saving_settings_keeps_the_admin_signed_in_and_shows_the_change(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($env, "APP_NAME=CityElites\nAPP_ENV=testing\nSESSION_DRIVER=array\n");
        $this->app->instance(EnvFileService::class, new EnvFileService($env));
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        $this->actingAs($admin)->post(route('admin.settings.update'), ['env' => ['APP_NAME' => 'City Elites', 'APP_ENV' => 'testing', 'SESSION_DRIVER' => 'array']])
            ->assertRedirect(route('admin.settings.index'))->assertSessionHas('admin_success');
        $this->assertStringContainsString('APP_NAME="City Elites"', file_get_contents($env));
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('City Elites')->assertSee('signs every member out', false);

        @unlink($env);
    }
}
