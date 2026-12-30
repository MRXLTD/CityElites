<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_health_is_public_and_returns_json(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure(['status', 'version', 'time'])
            ->assertJsonPath('status', 'ok');
    }

    public function test_session_answers_guests_with_null_and_users_with_themselves(): void
    {
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user', null);

        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/session')
            ->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_me_requires_authentication_and_returns_json_not_a_redirect(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->get('/api/v1/me', ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_me_returns_the_signed_in_user_over_a_bearer_token(): void
    {
        $user = User::factory()->create(['account_type' => 'influencer']);
        $token = $user->createToken('test-device')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('username', $user->username)
            ->assertJsonPath('account_type', 'influencer')
            ->assertJsonMissingPath('password');
    }

    public function test_a_revoked_token_stops_working(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-device')->plainTextToken;
        $user->tokens()->delete();

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_the_committed_openapi_file_matches_the_code(): void
    {
        // The code defaults, not the live values in .env: the document carries them.
        config(['app.description_min_length' => 30, 'app.description_max_length' => 500]);
        $tmp = tempnam(sys_get_temp_dir(), 'openapi');
        Artisan::call('scramble:export', ['--path' => $tmp]);
        $generated = json_decode((string) file_get_contents($tmp), true);
        @unlink($tmp);

        $committed = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true);

        // Never assertSame(): working out the difference of the two takes a minute and a half.
        $this->assertTrue(
            $generated === $committed,
            'docs/openapi.json is out of date. Run `DB_DATABASE=influencer_testing DESCRIPTION_MIN_LENGTH=30 DESCRIPTION_MAX_LENGTH=500 php artisan scramble:export --path=docs/openapi.json && npm --prefix clients run api:generate`.'
        );
    }
}
