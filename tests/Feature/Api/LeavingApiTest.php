<?php

namespace Tests\Feature\Api;

use App\Mail\PausedCardWarningMail;
use App\Models\AppNotification;
use App\Models\CancelledCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Leave: pause (comes back on sign-in, cancelled after a year with a warning) or cancel the card (holder kept, number never reused). */
class LeavingApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_pausing_signs_out_hides_the_member_and_signing_in_brings_them_back(): void
    {
        $creator = $this->makeInfluencer();
        $user = $creator->user;
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/account/pause')->assertOk();
        $this->assertNotNull($user->fresh()->paused_at);
        $this->getJson('/api/v1/profiles/'.$user->username)->assertForbidden()->assertJsonPath('error.code', 'profile_unavailable');

        // Nothing reaches them while paused (the row is kept, no push).
        AppNotification::send($user->fresh(), 'v2_reminder', 'Visit tomorrow');

        // Signing in again (any signed-in request after the sign-out) reactivates.
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertNull($user->fresh()->paused_at);
        $this->getJson('/api/v1/profiles/'.$user->username)->assertOk();
    }

    public function test_a_year_paused_warns_a_week_before_then_cancels_the_card(): void
    {
        Mail::fake();
        $user = $this->makeInfluencer()->user;
        $number = $user->cardNumber();
        $user->forceFill(['paused_at' => now()->subDays(359)])->save();

        $this->artisan('members:sweep-paused')->assertSuccessful();
        Mail::assertSent(PausedCardWarningMail::class, fn ($m) => $m->hasTo($user->email));
        $this->assertNotNull($user->fresh()->pause_warned_at);

        $this->travel(7)->days();
        $this->artisan('members:sweep-paused')->assertSuccessful();
        $this->assertNull(User::find($user->id));
        $this->assertSame('inactive', CancelledCard::query()->where('card_number', $number)->value('how'));
    }

    public function test_cancel_my_card_needs_the_password_keeps_the_holder_and_never_reuses_the_number(): void
    {
        $user = $this->makeInfluencer()->user;
        $user->forceFill(['password' => Hash::make('secret-pass')])->save();
        $number = $user->cardNumber();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/account')->assertJsonPath('has_password', true);
        $this->postJson('/api/v1/account/delete', ['password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/v1/account/delete', ['password' => 'secret-pass', 'reason' => 'Moving abroad'])->assertOk();

        $this->assertNull(User::find($user->id));
        $card = CancelledCard::query()->sole();
        $this->assertSame([$number, $user->email, 'member', 'Moving abroad'], [$card->card_number, $card->email, $card->how, $card->reason]);

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.cancelled.index'))->assertOk()->assertSee(substr($number, 0, 4).' '.substr($number, 4))->assertSee('Moving abroad');
    }
}
