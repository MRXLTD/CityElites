<?php

namespace Tests\Feature\Api;

use App\Domain\Membership\Setup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** An email address and a phone number belong to one member (user decision 2026-12-31). */
class TakenContactsApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private const PHONE = 'Another member already uses this phone number. If it’s yours, please write to us.';

    private const EMAIL = 'Another member already uses this email address. If it’s yours, please write to us.';

    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->first = $this->makeInfluencer()->user;
        $this->second = $this->makeInfluencer()->user;
        $this->second->forceFill(['setup_completed_at' => now(), 'setup_done' => Setup::steps($this->second)])->save();
        $this->first->influencerProfile->forceFill(['phone' => '+371 29 001 122'])->save();
        $this->second->influencerProfile->forceFill(['phone' => '+37129003344'])->save();
    }

    private function check(array $what, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->second)->postJson('/api/v1/account/contact/check', $what)->assertOk();
    }

    public function test_a_phone_number_an_approved_member_has_is_said_and_refused(): void
    {
        $this->check(['phone' => '+37129001122'])->assertExactJson(['email' => null, 'phone' => self::PHONE]);
        $this->patchJson('/api/v1/account', ['phone' => '+37129001122'])->assertStatus(422)->assertJsonPath('errors.phone.0', self::PHONE);
        $this->assertSame('+37129003344', $this->second->influencerProfile->fresh()->phone);

        // One's own is one's own.
        $this->check(['phone' => '+37129003344'])->assertJsonPath('phone', null);
        $this->patchJson('/api/v1/account', ['phone' => '+371 29003344'])->assertOk();

        // Nobody has been approved with it yet.
        $this->first->forceFill(['account_status' => 1])->save();
        $this->check(['phone' => '+37129001122'])->assertJsonPath('phone', null);
    }

    /** A creator and a brand may have the same number (user decision 2026-12-31), two brands may not. */
    public function test_creators_and_brands_are_told_apart(): void
    {
        [$one, $other] = [$this->makeBrand(), $this->makeBrand()];
        $this->check(['phone' => '+37129001122'], $one->user)->assertJsonPath('phone', null);
        $this->patchJson('/api/v1/account', ['contact_phone' => '+37129001122'])->assertOk();
        $this->check(['phone' => '+37129001122'], $other->user)->assertJsonPath('phone', self::PHONE);
        $this->patchJson('/api/v1/account', ['contact_phone' => '+37129001122'])->assertStatus(422)->assertJsonValidationErrors('contact_phone');

        $one->forceFill(['contact_phone' => '+37129005566'])->save();
        $this->check(['phone' => '+37129005566'])->assertJsonPath('phone', null);
        $this->patchJson('/api/v1/account', ['phone' => '+37129005566'])->assertOk();
    }

    public function test_who_had_the_same_number_before_keeps_it_but_not_in_the_first_setup(): void
    {
        $this->second->influencerProfile->forceFill(['phone' => '+37129001122'])->save();
        $this->check(['phone' => '+37129001122'])->assertJsonPath('phone', null);
        $this->second->forceFill(['setup_completed_at' => null])->save();
        $this->check(['phone' => '+37129001122'])->assertJsonPath('phone', self::PHONE);
    }

    public function test_an_email_somebody_has_is_said_and_refused_whatever_its_capitals(): void
    {
        $theirs = strtoupper($this->first->email);
        $this->check(['email' => $theirs])->assertExactJson(['email' => self::EMAIL, 'phone' => null]);
        $this->postJson('/api/v1/account/email', ['email' => $theirs])->assertStatus(422)->assertJsonPath('errors.email.0', self::EMAIL);
        $this->check(['email' => strtoupper($this->second->email)])->assertJsonPath('email', 'That is already your email address.');
        $this->check(['email' => 'half@'])->assertJsonPath('email', null);
        $this->check(['email' => 'free@example.com'])->assertJsonPath('email', null);
        Mail::assertNothingSent();
    }

    public function test_only_who_is_logged_in_can_ask(): void
    {
        $this->postJson('/api/v1/account/contact/check', ['email' => $this->first->email])->assertUnauthorized();
    }

    public function test_the_admin_reads_who_has_it(): void
    {
        $admin = User::factory()->create(['account_type' => 'admin', 'account_status' => 2]);
        $form = ['name' => 'Leo', 'email' => $this->first->email, 'username' => $this->second->username, 'phone' => '+37129001122'];
        $this->actingAs($admin)->patch(route('admin.users.update', $this->second), $form)->assertSessionHasErrors(['email', 'phone']);
        $this->assertStringContainsString($this->first->displayName(), session('errors')->first('phone'));
    }
}
