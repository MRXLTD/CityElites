<?php

namespace Tests\Feature;

use App\Domain\Site\Maintenance;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Admins log in at /admin, beside whoever they are on the website (user decision 2026-12-31). */
class AdminLoginTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function admin(array $attributes = []): User
    {
        return $this->makeUser('admin', ['email' => 'boss@club.test', 'password' => bcrypt('correct horse')] + $attributes);
    }

    /** A browser that has just come: nobody is remembered by the test itself. */
    private function anew(): self
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this;
    }

    public function test_admin_shows_its_own_login_and_leads_on_to_the_page_asked_for(): void
    {
        $admin = $this->admin();
        $this->get('/admin/users?type=brand')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Email me a code instead')->assertSee('noindex', false);
        $this->post('/admin/login', ['email' => 'boss@club.test', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->post('/admin/login', ['email' => 'Boss@club.test', 'password' => 'correct horse'])->assertRedirect(url('/admin/users?type=brand'));
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk()->assertSee('Dashboard');
        $this->post('/admin/logout')->assertRedirect('/admin');
        $this->assertGuest();
        $this->getJson('/admin/users')->assertUnauthorized();
        $this->post('/admin/users/MAAAA/suspend')->assertRedirect('/admin');
    }

    public function test_a_code_does_instead_of_the_password(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $member = $this->makeInfluencer()->user;
        $this->post('/admin/login/code', ['email' => $member->email])->assertRedirect('/admin');
        Mail::assertNothingSent();
        $this->post('/admin/login/code', ['email' => $admin->email])->assertRedirect('/admin')->assertSessionHas('code_sent', $admin->email);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->url === null && ! str_contains($mail->render(), 'Or log in with one tap');
        });
        $this->get('/admin')->assertSee('a code is on its way');
        // It is for this door alone.
        $this->postJson('/api/v1/auth/login-code/verify', ['email' => $admin->email, 'code' => $code])->assertStatus(422);
        $this->post('/admin/login/verify', ['email' => $admin->email, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/login/verify', ['email' => $admin->email, 'code' => $code])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_members_and_suspended_admins_do_not_come_in_and_tries_are_counted(): void
    {
        $member = $this->makeInfluencer()->user;
        $this->post('/admin/login', ['email' => $member->email, 'password' => 'password'])->assertSessionHasErrors(['password' => 'The email or password is not correct.']);
        $this->actingAs($member)->get('/admin')->assertOk()->assertSee('Email me a code instead');
        $this->actingAs($member)->get('/admin/users')->assertRedirect('/admin');
        $this->anew();

        $admin = $this->admin(['suspended_at' => now()]);
        foreach (range(1, 5) as $_) {
            $this->post('/admin/login', ['email' => $admin->email, 'password' => 'correct horse'])->assertSessionHasErrors(['password' => 'The email or password is not correct.']);
        }
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'correct horse'])->assertSessionHasErrors(['password' => 'Too many attempts. Wait a minute and try again.']);
        $this->assertGuest();
    }

    public function test_the_two_sides_have_a_session_each(): void
    {
        $admin = $this->admin();
        $cookie = fn ($response, string $name): ?Cookie => collect($response->headers->getCookies())->first(fn (Cookie $c) => $c->getName() === $name);
        $member = (string) config('session.cookie');

        $here = $cookie($this->post('/admin/login', ['email' => $admin->email, 'password' => 'correct horse']), $member.'-admin');
        $this->assertSame('/admin', $here?->getPath());
        $this->anew();
        $site = $this->get('/how-it-works')->assertOk();
        $this->assertSame('/', $cookie($site, $member)?->getPath());
        $this->assertNull($cookie($site, $member.'-admin'));
    }

    public function test_the_website_knows_members_only(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'correct horse'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_credentials');
        $this->postJson('/api/v1/auth/login-code', ['email' => $admin->email])->assertStatus(202);
        Mail::assertNothingSent();

        // Still logged in on the website from before: a guest there from now on, and no detour.
        $this->actingAs($admin)->get('/how-it-works')->assertOk();
        $this->assertGuest();
    }

    public function test_an_admin_looks_at_the_website_while_the_club_is_closed(): void
    {
        $admin = $this->admin();
        Maintenance::set(true);
        $pass = collect($this->actingAs($admin)->get('/admin')->assertOk()->headers->getCookies())->first(fn (Cookie $c) => $c->getName() === 'open-for-admin');
        $this->assertSame('/', $pass?->getPath());
        $this->anew()->get('/how-it-works')->assertStatus(503);
        $this->withCookie('open-for-admin', (string) $admin->id)->get('/how-it-works')->assertOk();
        $this->withCookie('open-for-admin', (string) $this->makeInfluencer()->user->id)->get('/how-it-works')->assertStatus(503);
    }
}
