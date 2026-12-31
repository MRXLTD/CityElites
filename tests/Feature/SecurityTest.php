<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_the_admin_and_the_website_are_apart(): void
    {
        $this->actingAs($this->makeUser('brand'))->get('/admin')->assertOk()->assertSee('Email me a code instead');

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get('/discover')->assertOk();
        $this->assertGuest();
    }

    public function test_an_unverified_account_gets_no_admin_page(): void
    {
        $this->actingAs($this->makeUser('influencer', ['account_status' => 0]))
            ->get('/admin')->assertOk()->assertSee('Email me a code instead')->assertDontSee('Dashboard');
    }
}
