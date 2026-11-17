<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_unused_fortify_endpoints_are_not_routed(): void
    {
        $user = $this->makeUser('influencer');

        // Would have changed users.email with no confirmation code.
        $this->actingAs($user)->putJson('/user/profile-information', ['name' => 'x', 'email' => 'new@example.test'])->assertNotFound();
        $this->actingAs($user)->postJson('/user/two-factor-authentication')->assertNotFound();
        $this->assertNotSame('new@example.test', $user->fresh()->email);
    }

    public function test_otp_resend_is_throttled_with_a_friendly_redirect(): void
    {
        Mail::fake();
        $user = $this->makeUser('influencer', ['account_status' => 0]);

        $this->actingAs($user)->post(route('verification.resend'))->assertRedirect();
        $this->actingAs($user)->post(route('verification.resend'))->assertRedirect();
        $this->actingAs($user)->from('/')->post(route('verification.resend'))
            ->assertRedirect('/')
            ->assertSessionHas('app_error');
    }

    public function test_admin_area_is_hidden_from_non_admins_and_admins_are_confined(): void
    {
        $this->actingAs($this->makeUser('brand'))->get('/admin')->assertNotFound();

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get('/dashboard')->assertRedirect('/admin');
        $this->actingAs($admin)->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_unverified_users_are_bounced_from_app_pages(): void
    {
        $this->actingAs($this->makeUser('influencer', ['account_status' => 0]))
            ->get('/dashboard')->assertRedirect('/classic');
    }

    public function test_chat_poll_ignores_a_garbage_since_cursor(): void
    {
        $offer = $this->makeOffer($this->makeBrand());
        $application = $this->makeApplication($offer, $this->makeInfluencer());
        $conversation = $application->conversation()->first();

        $this->actingAs($this->brandUser($offer))
            ->getJson(route('chats.poll', $conversation).'?after_id=0&since=not-a-date')
            ->assertOk();
    }
}
