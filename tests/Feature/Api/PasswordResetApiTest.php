<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\LoginCodes;
use App\Mail\LoginCodeMail;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Forgot password: a code or a link from one email; saving signs in. */
class PasswordResetApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private const NEW = 'N3w-passw0rd!';

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->member = $this->makeInfluencer()->user;
    }

    private function ask(): PasswordResetMail
    {
        $this->postJson(route('api.v1.auth.forgot'), ['email' => strtoupper($this->member->email)])
            ->assertStatus(202)->assertJsonPath('resend_after', 30);
        $sent = null;
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$sent) {
            $sent = $mail;

            return $mail->hasTo($this->member->email);
        });

        return $sent;
    }

    private function linkToken(PasswordResetMail $mail): string
    {
        return basename((string) parse_url($mail->url, PHP_URL_PATH));
    }

    private function save(string $token, array $more = [])
    {
        return $this->postJson(route('api.v1.auth.reset'), $more + ['token' => $token, 'email' => $this->member->email, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
    }

    public function test_the_email_carries_the_code_and_the_link(): void
    {
        $mail = $this->ask();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $mail->code);
        $this->assertStringStartsWith($mail->code.' is your ', $mail->envelope()->subject);
        $this->assertStringContainsString('/password/reset/'.$this->linkToken($mail).'?email='.urlencode($this->member->email), $mail->url);
        $this->assertStringContainsString(e($mail->url), $mail->render());
    }

    public function test_the_code_leads_to_a_new_password_and_signs_in(): void
    {
        $old = $this->member->createToken('old phone')->accessToken->id;
        $mail = $this->ask();

        $token = $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $mail->code])->assertOk()->json('token');
        // Spent, and the emailed link ends with it.
        $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $mail->code])->assertStatus(422)->assertJsonPath('error.code', 'invalid_code');
        $this->save($this->linkToken($mail))->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_link');

        // A refused password keeps the token usable.
        $this->save($token, ['password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
        $this->save($token, ['device_name' => 'iPhone'])->assertOk()
            ->assertJsonPath('user.email', $this->member->email)->assertJsonPath('token', fn ($t) => is_string($t) && $t !== '');
        $this->assertTrue(Hash::check(self::NEW, $this->member->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $old]);
        $this->save($token)->assertStatus(422);
    }

    public function test_the_link_signs_in_on_the_web_and_ends_the_code(): void
    {
        $mail = $this->ask();
        $this->save('wrong')->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_link');
        $this->assertGuest('web');
        $this->save($this->linkToken($mail))->assertOk()->assertJsonPath('token', null);
        $this->assertAuthenticatedAs($this->member, 'web');
        $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $mail->code])->assertStatus(422);
    }

    public function test_login_and_reset_codes_are_not_interchangeable(): void
    {
        $reset = $this->ask()->code;
        $this->postJson(route('api.v1.auth.login-code.verify'), ['email' => $this->member->email, 'code' => $reset])->assertStatus(422);

        $login = null;
        app(LoginCodes::class)->send($this->member->email);
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $m) use (&$login) {
            $login = $m->code;

            return true;
        });
        if ($login !== $reset) {
            $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $login])->assertStatus(422);
        }
        // Asking for one does not end the other.
        $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $reset])->assertOk();
    }

    public function test_five_wrong_tries_spend_the_code(): void
    {
        $code = $this->ask()->code;
        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $i) {
            $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $wrong])->assertStatus(422);
        }
        $this->postJson(route('api.v1.auth.reset.code'), ['email' => $this->member->email, 'code' => $code])->assertStatus(422);
    }

    public function test_an_unknown_address_and_a_suspended_admin_get_the_same_answer_and_no_email(): void
    {
        $admin = $this->makeUser('admin', ['suspended_at' => now()]);
        foreach (['nobody@example.test', $admin->email] as $email) {
            $this->postJson(route('api.v1.auth.forgot'), ['email' => $email])->assertStatus(202)->assertExactJson(['status' => 'sent', 'resend_after' => 30]);
        }
        Mail::assertNothingSent();
    }
}
