<?php

namespace Tests\Feature\Api;

use App\Domain\Billing\Plan;
use App\Domain\Identity\EmailLogins;
use App\Domain\Identity\LoginCode;
use App\Mail\MembershipWelcome;
use App\Mail\PlanMail;
use App\Mail\UnreadMessagesMail;
use App\Mail\WeeklyInvitationsMail;
use App\Models\User;
use App\Support\AppLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The buttons of our emails log their reader in (user decision 2026-12-31). */
class EmailLoginApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ios.url_schemes' => 'someclub']);
        $this->member = $this->makeInfluencer()->user;
    }

    private function login(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['login'] ?? null;
    }

    private function use(?string $token)
    {
        return $this->postJson('/api/v1/auth/login-link', ['token' => $token, 'device_name' => 'iPhone']);
    }

    public function test_a_button_logs_its_reader_in_once_for_a_week(): void
    {
        $url = AppLink::to('/bookings/CABCD', $this->member);
        $this->assertStringContainsString('/open?to=/bookings/CABCD&app=someclub&login=', $url);
        $first = $this->login($url);
        $second = $this->login(AppLink::to('/inbox', $this->member));
        $this->assertDatabaseMissing('login_codes', ['link_hash' => $first]);

        $this->use($first)->assertOk()->assertJsonPath('user.id', $this->member->id);
        $this->use($first)->assertStatus(422)->assertJsonPath('error.code', 'invalid_link');

        // The other emails' buttons still work, until the week is over.
        $this->travel(EmailLogins::DAYS * 24 - 1)->hours();
        $this->use($second)->assertOk();
        $late = $this->login(AppLink::to('/inbox', $this->member));
        $this->travel(EmailLogins::DAYS * 24 + 1)->hours();
        $this->use($late)->assertStatus(422);
    }

    public function test_an_account_that_is_gone_by_the_time_its_email_leaves_gets_no_login(): void
    {
        User::query()->whereKey($this->member->id)->delete();
        $this->assertNull($this->login(AppLink::to('/', $this->member)));
    }

    public function test_it_never_stands_in_for_a_code_and_a_code_does_not_end_it(): void
    {
        $token = $this->login(AppLink::to('/', $this->member));
        $this->postJson('/api/v1/auth/login-code', ['email' => $this->member->email])->assertStatus(202);
        $this->assertSame(1, LoginCode::query()->where('purpose', 'login')->whereNull('used_at')->count());
        $this->use($token)->assertOk();
    }

    public function test_a_new_password_a_new_address_and_logging_out_everywhere_end_them(): void
    {
        foreach ([
            fn () => $this->member->forceFill(['password' => bcrypt('another one entirely')])->save(),
            fn () => $this->member->forceFill(['email' => 'new@example.com'])->save(),
            fn () => $this->member->signOutEverywhere(),
        ] as $change) {
            $token = $this->login(AppLink::to('/', $this->member));
            $change();
            $this->use($token)->assertStatus(422);
        }
        // Anything else leaves them alone.
        $token = $this->login(AppLink::to('/', $this->member));
        $this->member->forceFill(['name' => 'Another Name'])->save();
        $this->use($token)->assertOk();
    }

    public function test_money_admins_and_the_card_have_no_login_behind_their_buttons(): void
    {
        $brand = $this->makeBrand();
        $this->assertNull($this->login(AppLink::to('/settings/plan', $brand->user)));
        $this->assertNull($this->login(AppLink::to('/', $this->makeUser('admin'))));
        $plan = Plan::query()->orderByDesc('price_cents')->firstOrFail();
        $this->assertStringNotContainsString('login=', PlanMail::ended($brand, $plan)->render());

        // Activate your card stays as it was (user decision 2026-12-31).
        $creator = (new MembershipWelcome($this->member))->render();
        $this->assertStringContainsString('/activate/', $creator);
        $this->assertStringNotContainsString('login=', $creator);
        $this->assertSame(0, LoginCode::query()->count());
    }

    public function test_a_brand_and_the_people_of_its_team_get_their_own(): void
    {
        $brand = $this->makeBrand();
        $this->assertStringContainsString('login=', (new MembershipWelcome($brand->user))->render());
        $this->assertSame([$brand->user->id], LoginCode::query()->pluck('user_id')->all());

        $mail = new UnreadMessagesMail($this->member, [['name' => 'Anna', 'code' => 'CABCD', 'title' => 'Lunch', 'count' => 1, 'preview' => 'Hello']]);
        $this->assertStringContainsString('/open?to=/inbox/CABCD&amp;app=someclub&amp;login=', $mail->render());
    }

    public function test_every_invitation_of_the_weekly_email_leads_in(): void
    {
        $one = ['title' => 'Lunch', 'brand' => 'Anna', 'place' => 'Riga', 'dates' => '01.02.2027', 'image' => null];
        $html = (new WeeklyInvitationsMail($this->member, [['url' => url('/discover/EABCD')] + $one, ['url' => url('/discover/EABCE')] + $one], 2))->render();
        $this->assertSame(1, LoginCode::query()->count());
        $this->assertSame(1, preg_match_all('/to=\/discover\/EABCD&amp;app=someclub&amp;login=(\w{48})/', $html, $m));
        $this->assertStringContainsString('to=/discover/EABCE&amp;app=someclub&amp;login='.$m[1][0], $html);
    }
}
