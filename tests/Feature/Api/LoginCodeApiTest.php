<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\LoginCode;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class LoginCodeApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->member = $this->makeInfluencer()->user;
    }

    /** Asks for a code and returns the emailed message. */
    private function ask(?string $scheme = null): LoginCodeMail
    {
        $this->postJson(route('api.v1.auth.login-code'), array_filter(['email' => strtoupper($this->member->email), 'app_scheme' => $scheme]))
            ->assertStatus(202)->assertJsonPath('resend_after', 30);
        $sent = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$sent) {
            $sent = $mail;

            return $mail->hasTo($this->member->email);
        });

        return $sent;
    }

    private function tokenFrom(LoginCodeMail $mail): string
    {
        return basename(parse_url($mail->url, PHP_URL_PATH));
    }

    public function test_without_a_password_the_code_comes_at_once_and_no_password_is_offered(): void
    {
        $start = fn (string $email) => $this->postJson(route('api.v1.auth.start'), ['email' => $email])->assertOk()->json('password');

        $this->assertTrue($start($this->member->email));
        $this->assertTrue($start('nobody@example.com'), 'An address nobody has looks like one with a password');
        Mail::assertNothingSent();

        $this->member->forceFill(['password_set_at' => null])->save();
        $this->assertFalse($start(strtoupper($this->member->email)));
        Mail::assertSent(LoginCodeMail::class, 1);
    }

    public function test_a_code_signs_in_once_and_the_email_carries_code_and_link(): void
    {
        $mail = $this->ask();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $mail->code);
        $this->assertStringStartsWith($mail->code.' is your ', $mail->envelope()->subject);
        $this->assertStringContainsString('/login/link/', $mail->url);
        $html = $mail->render();
        $this->assertStringContainsString($mail->url, $html);

        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $mail->code, 'device_name' => 'iPhone'])
            ->assertOk()->assertJsonPath('user.email', $this->member->email)->assertJsonPath('token', fn ($t) => is_string($t) && $t !== '');

        // Spent: neither the code nor the link works again.
        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $mail->code])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_code');
        $this->postJson(route('api.v1.auth.login-link'), ['token' => $this->tokenFrom($mail)])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_link');
    }

    public function test_the_link_signs_in_on_the_web_session(): void
    {
        $mail = $this->ask();
        $this->postJson(route('api.v1.auth.login-link'), ['token' => $this->tokenFrom($mail)])
            ->assertOk()->assertJsonPath('token', null);
        $this->assertAuthenticatedAs($this->member, 'web');
    }

    public function test_five_wrong_tries_spend_the_code(): void
    {
        $mail = $this->ask();
        $wrong = $mail->code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $i) {
            $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $wrong])->assertStatus(422);
        }
        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $mail->code])
            ->assertStatus(422);
    }

    public function test_codes_expire_and_a_new_code_replaces_the_last(): void
    {
        $first = $this->ask();
        $this->travel(31)->seconds();
        Mail::fake();
        $second = $this->ask();
        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $first->code])->assertStatus(422);

        $this->travel(11)->minutes();
        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $second->code])->assertStatus(422);
    }

    public function test_an_unknown_address_and_a_suspended_admin_get_the_same_answer_and_no_email(): void
    {
        $admin = $this->makeUser('admin', ['suspended_at' => now()]);
        foreach (['nobody@example.test', $admin->email] as $email) {
            $this->postJson(route('api.v1.auth.login-code'), ['email' => $email])->assertStatus(202);
        }
        Mail::assertNothingSent();
    }

    public function test_one_code_per_thirty_seconds_per_member(): void
    {
        $this->ask();
        $this->postJson(route('api.v1.auth.login-code'), ['email' => $this->member->email])->assertStatus(202);
        Mail::assertSentCount(1);
        $this->assertSame(1, LoginCode::query()->count());
    }

    public function test_the_link_always_names_the_app_and_only_ours(): void
    {
        config(['services.ios.url_schemes' => 'com.example.members']);
        $mail = $this->ask('com.example.members');
        $this->assertStringEndsWith('?app=com.example.members', $mail->url);

        $this->travel(31)->seconds();
        Mail::fake();
        $other = $this->ask('evil.scheme');
        $this->assertStringEndsWith('?app=com.example.members', $other->url);

        // The website asked: on an iPhone the link still offers the app (user decision 2026-12-31).
        $this->travel(31)->seconds();
        Mail::fake();
        $this->assertStringEndsWith('?app=com.example.members', $this->ask()->url);
    }

    public function test_the_link_page_is_served(): void
    {
        $this->get('/login/link/abc123')->assertOk();
    }
}
