<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\ThreadService;
use App\Mail\ConfirmCodeMail;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;
use ZipArchive;

/** Settings → Privacy & security: the password, sign-ins, and one's own data (user decision 2026-12-25). */
class PrivacyApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function phone(User $user, string $name = 'iPhone'): string
    {
        return $user->createToken($name)->plainTextToken;
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function browser(User $user, string $id, string $agent): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '203.0.113.7', 'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->subMinutes(5)->getTimestamp()]);
    }

    public function test_a_new_password_needs_the_old_one_and_ends_the_other_sign_ins(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->makeInfluencer()->user;
        $user->forceFill(['password' => Hash::make('old-password')])->save();
        [$here, $other] = [$this->phone($user), $this->phone($user, 'iPad')];
        $this->browser($user, 'web-session', 'Mozilla/5.0 (Macintosh) Safari/605');
        $new = ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'];

        $this->as($here)->putJson('/api/v1/account/password', $new)->assertStatus(422);
        $this->as($here)->putJson('/api/v1/account/password', ['current_password' => 'wrong', ...$new])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->as($here)->putJson('/api/v1/account/password', ['current_password' => 'old-password', 'password' => 'new-password-1', 'password_confirmation' => 'other'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->as($here)->putJson('/api/v1/account/password', ['current_password' => 'old-password', ...$new])->assertOk();

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
        $this->as($here)->getJson('/api/v1/me')->assertOk();
        $this->as($other)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_who_never_chose_a_password_confirms_with_a_code(): void
    {
        Mail::fake();
        $user = $this->makeInfluencer()->user;
        $user->forceFill(['password_set_at' => null])->save();
        $token = $this->phone($user);
        $this->as($token)->getJson('/api/v1/account')->assertJsonPath('has_password', false);
        $new = ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'];

        $this->as($token)->postJson('/api/v1/account/confirm-code', ['for' => 'anything'])->assertStatus(422);
        $this->as($token)->postJson('/api/v1/account/confirm-code', ['for' => 'password'])->assertStatus(202);
        $mail = Mail::sent(ConfirmCodeMail::class)->sole();
        $code = $mail->code;
        $this->assertSame($code.' is your code to change your password', $mail->envelope()->subject);
        // It does what the email says and nothing else.
        $this->as($token)->postJson('/api/v1/account/delete', ['code' => $code])->assertStatus(422);
        $this->postJson('/api/v1/auth/login-code/verify', ['email' => $user->email, 'code' => $code])->assertStatus(422);
        $this->as($token)->putJson('/api/v1/account/password', ['code' => $code === '000000' ? '111111' : '000000', ...$new])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->as($token)->putJson('/api/v1/account/password', ['code' => $code, ...$new])->assertOk();
        $this->as($token)->getJson('/api/v1/account')->assertJsonPath('has_password', true);
    }

    public function test_cancelling_a_card_has_an_email_that_says_so(): void
    {
        Mail::fake();
        $user = $this->makeInfluencer()->user;
        $user->forceFill(['password_set_at' => null])->save();
        $token = $this->phone($user);
        $this->as($token)->postJson('/api/v1/account/confirm-code', ['for' => 'leave'])->assertStatus(202);
        Mail::assertNotSent(LoginCodeMail::class);
        $mail = Mail::sent(ConfirmCodeMail::class)->sole();
        $this->assertSame($mail->code.' is your code to cancel your card', $mail->envelope()->subject);
        $this->assertStringNotContainsStringIgnoringCase('login code', $mail->render());
        $this->as($token)->postJson('/api/v1/account/delete', ['code' => $mail->code])->assertOk()->assertJsonPath('deleted', true);

        $brand = $this->makeBrand()->user;
        $this->as($this->phone($brand))->postJson('/api/v1/account/confirm-code', ['for' => 'leave'])->assertStatus(202);
        $this->assertStringEndsWith('is your code to cancel your membership', Mail::sent(ConfirmCodeMail::class)->last()->envelope()->subject);
    }

    /** iPhone builds before 0.18.0 ask for a login code; nobody else can use one here. */
    public function test_older_builds_confirm_with_a_login_code(): void
    {
        Mail::fake();
        $user = $this->makeInfluencer()->user;
        $token = $this->phone($user);
        $this->postJson('/api/v1/auth/login-code', ['email' => $user->email])->assertSuccessful();
        $code = Mail::sent(LoginCodeMail::class)->sole()->code;
        $new = ['code' => $code, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'];
        $this->as($token)->putJson('/api/v1/account/password', $new)->assertStatus(422);
        $this->as($token)->putJson('/api/v1/account/password', $new, ['X-App-Version' => '0.18.0 (300)'])->assertStatus(422);
        $this->as($token)->putJson('/api/v1/account/password', $new, ['X-App-Version' => '0.17.2 (202)'])->assertOk();
    }

    public function test_the_list_of_sign_ins_ends_one_or_all_others(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->makeInfluencer()->user;
        $stranger = $this->makeInfluencer()->user;
        [$here, $old] = [$this->phone($user), $this->phone($user, 'Old iPhone')];
        $foreign = $this->phone($stranger);
        $this->browser($user, 'mac-session', 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Version/18 Safari/605');
        $this->browser($stranger, 'their-session', 'Mozilla/5.0 (Windows NT 10.0) Chrome/130 Safari/537');

        $list = $this->as($here)->getJson('/api/v1/account/sign-ins')->assertOk()->assertJsonCount(3, 'data')->json('data');
        $this->assertTrue($list[0]['current']);
        $this->assertEqualsCanonicalizing(['iPhone', 'Old iPhone', 'Safari on Mac'], array_column($list, 'name'));
        // The answer never holds the key to a session.
        $this->assertStringNotContainsString('mac-session', json_encode($list));

        $id = collect($list)->firstWhere('name', 'Safari on Mac')['id'];
        $this->as($foreign)->deleteJson("/api/v1/account/sign-ins/{$id}")->assertNotFound();
        $this->as($here)->deleteJson("/api/v1/account/sign-ins/{$id}")->assertOk()->assertJsonCount(2, 'data');
        $this->as($here)->deleteJson('/api/v1/account/sign-ins/app-'.$stranger->tokens()->value('id'))->assertNotFound();
        $this->as($here)->deleteJson('/api/v1/account/sign-ins')->assertOk()->assertJsonCount(1, 'data');
        $this->as($old)->getJson('/api/v1/me')->assertUnauthorized();
        $this->as($foreign)->getJson('/api/v1/me')->assertOk();
    }

    public function test_everybody_sees_a_profile_and_nobody_can_switch_that_off(): void
    {
        $user = $this->makeInfluencer()->user;
        $url = '/api/v1/profiles/'.$user->username;
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/account')->assertJsonMissingPath('guests_see_profile');
        $this->patchJson('/api/v1/account', ['guests_see_profile' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertOk();
    }

    public function test_the_download_holds_the_members_own_data_and_nobody_elses_address(): void
    {
        $creator = $this->makeInfluencer();
        $creator->forceFill(['phone' => '+37129001122', 'born_on' => '1995-03-14'])->save();
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2]);
        $c = app(CollaborationMachine::class)->request($creator, $offer, $slot, 'Hello there');
        app(CollaborationMachine::class)->accept($c, $brand->user);
        app(ThreadService::class)->send($c->fresh(), $creator->user, 'See you <b>soon</b>');
        app(ThreadService::class)->send($c->fresh(), $brand->user, 'Looking forward to it');

        Sanctum::actingAs($creator->user);
        $answer = $this->get('/api/v1/account/export')->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = $answer->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $page = $zip->getFromName('index.html');
        $data = $zip->getFromName('data.json');
        $zip->close();

        foreach (['+37129001122', '14.03.1995', $creator->user->email, 'Looking forward to it', 'Hello there'] as $own) {
            $this->assertStringContainsString($own, $data);
        }
        $this->assertStringNotContainsString($brand->user->email, $data);
        $this->assertStringNotContainsString((string) $brand->contact_phone ?: 'no-phone', $data);
        $this->assertStringContainsString('See you &lt;b&gt;soon', $page);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/account/export')->assertUnauthorized();
    }
}
