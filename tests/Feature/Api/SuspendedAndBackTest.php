<?php

namespace Tests\Feature\Api;

use App\Domain\Membership\Leaving;
use App\Domain\SupportDesk\SupportTicket;
use App\Mail\LoginCodeMail;
use App\Mail\PasswordResetMail;
use App\Mail\SupportTicketMail;
use App\Mail\SupportTicketReplyMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * A suspended member still logs in, and then only sees that they are suspended,
 * with Get support and Log out; support answers by email. Whoever ends a pause
 * by logging in is welcomed back once (user decisions 2026-12-25).
 */
class SuspendedAndBackTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        $this->member = $this->makeInfluencer()->user;
    }

    private function suspend(User $user): User
    {
        $user->forceFill(['suspended_at' => now()])->save();

        return $user;
    }

    public function test_a_suspended_member_gets_a_code_and_logs_in_to_nothing_but_the_page_that_says_so(): void
    {
        $this->suspend($this->member);
        $this->postJson('/api/v1/auth/login-code', ['email' => $this->member->email])->assertStatus(202);
        $code = Mail::sent(LoginCodeMail::class)->sole()->code;
        $this->postJson('/api/v1/auth/login-code/verify', ['email' => $this->member->email, 'code' => $code])
            ->assertOk()->assertJsonPath('user.suspended', true);
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.suspended', true)->assertJsonPath('user.username', $this->member->username);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('suspended', true);

        foreach (['inbox', 'inbox/summary', 'notifications', 'invitations', 'collaborations', 'account', 'me/card', 'support/tickets'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden()->assertJsonPath('error.code', 'account_suspended');
        }
        $this->patchJson('/api/v1/me/preferences', ['theme_mode' => 'light'])->assertForbidden();
        $this->postJson('/api/v1/me/devices', ['token' => str_repeat('ab', 32)])->assertForbidden();

        // The website opens (its page then says so) and keeps them logged in; nothing else on the web does.
        $this->get('/inbox')->assertOk();
        $this->get('/how-it-works')->assertOk();
        $this->getJson('/push/subscriptions')->assertStatus(405);
        $this->postJson('/push/subscriptions', [])->assertForbidden();
        $this->assertAuthenticated('web');

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/session')->assertJsonPath('user', null);
    }

    public function test_a_suspended_member_sets_a_new_password_and_is_logged_in(): void
    {
        $this->suspend($this->member);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->member->email])->assertStatus(202);
        $code = Mail::sent(PasswordResetMail::class)->sole()->code;
        $token = $this->postJson('/api/v1/auth/reset-password/code', ['email' => $this->member->email, 'code' => $code])->assertOk()->json('token');
        $new = 'N3w-passw0rd!';
        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => $this->member->email, 'password' => $new, 'password_confirmation' => $new])
            ->assertOk()->assertJsonPath('user.suspended', true);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $this->member->email, 'password' => $new])->assertOk()->assertJsonPath('user.suspended', true);
    }

    public function test_an_iphone_build_without_that_page_keeps_the_refusal_it_knows(): void
    {
        $this->suspend($this->member);
        $login = ['email' => $this->member->email, 'password' => 'password', 'device_name' => 'iPhone'];
        $this->postJson('/api/v1/auth/login', $login)->assertForbidden()->assertJsonPath('error.code', 'account_suspended')->assertJsonPath('error.message', 'Your card has been deactivated.');
        $brand = $this->suspend($this->makeBrand()->user);
        $this->postJson('/api/v1/auth/login', ['email' => $brand->email] + $login)->assertForbidden()->assertJsonPath('error.message', 'Your membership has been deactivated.');
        $this->postJson('/api/v1/auth/login', $login, ['X-App-Version' => '0.13.0 (44)'])->assertForbidden();
        $newer = ['X-App-Version' => '0.14.0 (45)'];
        $token = $this->postJson('/api/v1/auth/login', $login, $newer)->assertOk()->assertJsonPath('user.suspended', true)->json('token');
        $this->withToken($token)->getJson('/api/v1/me', $newer)->assertOk()->assertJsonPath('suspended', true);
        $this->getJson('/api/v1/inbox', $newer)->assertForbidden();
        // Suspended while an older one is logged in: that is over, as for a login that ended.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_a_suspended_admin_gets_nothing(): void
    {
        $admin = $this->suspend($this->makeUser('admin'));
        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password'])->assertForbidden()->assertJsonPath('error.code', 'account_suspended');
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/me')->assertForbidden();
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user', null);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->get('/admin')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_support_is_written_to_from_that_page_and_answers_by_email_with_everything(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $this->actingAs($this->member, 'sanctum')->postJson('/api/v1/support/suspended', ['message' => 'I only have a question.'])->assertNotFound();

        $this->suspend($this->member);
        $this->postJson('/api/v1/support/suspended', ['message' => 'Hi'])->assertStatus(422);
        $this->postJson('/api/v1/support/suspended', ['message' => 'Why was I suspended? I kept every date.'])
            ->assertStatus(202)->assertJsonPath('email', $this->member->email);
        // More to say goes into the same request.
        $this->postJson('/api/v1/support/suspended', ['message' => 'And here is what the brand wrote.'])->assertStatus(202);
        $ticket = SupportTicket::query()->sole();
        $this->assertSame(2, $ticket->messages()->count());
        Mail::assertSent(SupportTicketMail::class, 2);
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin)->get(route('admin.support.index'))->assertOk()->assertSee('Suspended');
        $this->actingAs($admin)->get(route('admin.support.show', $ticket))->assertOk()->assertSee('This member is suspended')->assertSee($this->member->email);
        $this->actingAs($admin)->post(route('admin.support.reply', $ticket), ['body' => 'It was a mistake, sorry.', 'file' => UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf')])
            ->assertSessionHas('admin_success', 'Answer emailed.');
        Mail::assertSent(SupportTicketReplyMail::class, function (SupportTicketReplyMail $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('It was a mistake, sorry.', $html);
            $this->assertStringContainsString('Reply to this email', $html);
            $this->assertStringNotContainsString('/me/support/', $html);
            $this->assertCount(1, $mail->attachments());
            $this->assertTrue($mail->hasFrom((string) config('app.support_email')));

            return $mail->hasTo($this->member->email);
        });

        // Back in the club the conversation goes on in the app, as everyone's does.
        $this->member->forceFill(['suspended_at' => null])->save();
        $this->actingAs($admin)->post(route('admin.support.reply', $ticket), ['body' => 'Welcome back!'])->assertSessionHas('admin_success', 'Answer sent. The member is notified.');
        $last = Mail::sent(SupportTicketReplyMail::class)->last();
        $this->assertStringContainsString('/me/support/'.$ticket->code, $last->render());
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->member->fresh(), 'sanctum')->getJson('/api/v1/support/tickets')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_logging_in_ends_a_pause_and_welcomes_the_member_back_once(): void
    {
        app(Leaving::class)->pause($this->member);
        $this->getJson('/api/v1/session')->assertJsonPath('user', null);
        $this->postJson('/api/v1/auth/login', ['email' => $this->member->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.welcome_back', true)->assertJsonPath('user.suspended', false);
        $this->assertNull($this->member->fresh()->paused_at);
        // Still there after a reload, until they go on.
        $this->getJson('/api/v1/session')->assertJsonPath('user.welcome_back', true);
        $this->postJson('/api/v1/me/welcomed')->assertOk()->assertJsonPath('welcome_back', false);
        $this->getJson('/api/v1/session')->assertJsonPath('user.welcome_back', false);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => $this->member->email, 'password' => 'password'])->assertOk()->assertJsonPath('user.welcome_back', false);
    }

    public function test_nobody_is_welcomed_a_day_late_and_a_suspended_member_stays_paused(): void
    {
        $this->member->forceFill(['resumed_at' => now()->subHours(25)])->save();
        $this->actingAs($this->member, 'sanctum')->getJson('/api/v1/me')->assertOk()->assertJsonPath('welcome_back', false);
        $this->app['auth']->forgetGuards();

        $this->member->forceFill(['resumed_at' => null, 'paused_at' => now()->subWeek()])->save();
        $this->suspend($this->member);
        $this->postJson('/api/v1/auth/login', ['email' => $this->member->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.suspended', true)->assertJsonPath('user.welcome_back', false);
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertNotNull($this->member->fresh()->paused_at);
    }
}
