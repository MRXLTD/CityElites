<?php

namespace Tests\Feature;

use App\Domain\Site\Maintenance;
use App\Models\AdminAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** "We'll be right back", for everybody but our team (Admin → Settings). */
class MaintenanceTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_an_owner_closes_the_club_and_opens_it_again(): void
    {
        $owner = $this->makeUser('admin');
        $member = $this->makeInfluencer()->user;
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'manager']))->post(route('admin.settings.closed'), ['closed' => '1'])->assertForbidden();
        $this->actingAs($owner)->post(route('admin.settings.closed'), ['closed' => '1'])->assertSessionHas('admin_success');
        $this->assertTrue(Maintenance::isOn());
        $this->assertSame('settings.closed', AdminAction::query()->latest('id')->value('action'));

        // The admin goes on, and is told on every page.
        $this->get('/admin')->assertOk()->assertSee('The club is closed.');

        $this->app['auth']->forgetGuards();
        $this->actingAs($member);
        $this->get('/')->assertStatus(503)->assertSee('right back')->assertHeader('X-Closed', '1')->assertHeader('Retry-After', '60');
        $this->getJson('/api/v1/me')->assertStatus(503)->assertJsonPath('error.code', 'closed');

        // What must go on: the way in for admins, Stripe's messages, the server's own check.
        $this->app['auth']->forgetGuards();
        $this->get('/login')->assertOk();
        $this->getJson('/api/v1/session')->assertOk();
        $this->get('/up')->assertOk();
        $this->assertNotSame(503, $this->postJson('/api/v1/stripe/webhook')->status());

        $this->actingAs($owner)->post(route('admin.settings.closed'), ['closed' => '0'])->assertSessionHas('admin_success');
        $this->assertFalse(Maintenance::isOn());
        $this->app['auth']->forgetGuards();
        $this->actingAs($member)->getJson('/api/v1/me')->assertOk();
    }
}
