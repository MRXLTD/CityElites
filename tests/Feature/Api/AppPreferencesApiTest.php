<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\OfferSlot;
use App\Models\AppNotification;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\Fakes\FakeWebPushService;
use Tests\TestCase;

class AppPreferencesApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(WebPushService::class, new FakeWebPushService);
    }

    public function test_me_carries_appearance_accent_and_chime(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);

        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('theme_mode', 'dark')
            ->assertJsonPath('notification_sound_enabled', true)
            ->assertJsonStructure(['accent_color', 'image_url', 'home', 'push_key']);
    }

    public function test_preferences_update_only_the_fields_sent_and_validate(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);

        $this->patchJson('/api/v1/me/preferences', ['accent_color' => 'pink'])->assertOk()->assertJsonPath('accent_color', 'pink');
        $this->patchJson('/api/v1/me/preferences', ['theme_mode' => 'light', 'notification_sound_enabled' => false])
            ->assertOk()->assertJsonPath('theme_mode', 'light')->assertJsonPath('accent_color', 'pink')->assertJsonPath('notification_sound_enabled', false);
        $this->patchJson('/api/v1/me/preferences', ['accent_color' => 'chartreuse'])->assertStatus(422);
        $this->getJson('/api/v1/me')->assertJsonPath('discover_view', 'list');
        $this->patchJson('/api/v1/me/preferences', ['discover_view' => 'grid'])->assertOk()->assertJsonPath('discover_view', 'grid')->assertJsonPath('accent_color', 'pink');
        $this->patchJson('/api/v1/me/preferences', ['discover_view' => 'table'])->assertStatus(422);
        $this->patchJson('/api/v1/me/preferences', ['theme_mode' => 'sepia'])->assertStatus(422);
    }

    public function test_preferences_need_a_session(): void
    {
        $this->patchJson('/api/v1/me/preferences', ['accent_color' => 'pink'])->assertUnauthorized();
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }

    public function test_invitations_carry_map_coordinates_niches_and_age(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        Sanctum::actingAs($this->makeInfluencer()->user);

        $inv = $this->getJson("/api/v1/invitations/{$offer->code}")->assertOk()->json();
        $this->assertNotEmpty($inv['locations']);
        $this->assertIsFloat($inv['locations'][0]['lat']);
        $this->assertIsFloat($inv['locations'][0]['lng']);
        $this->assertIsArray($inv['niches']);
        $this->assertNotEmpty($inv['created_at']);
    }

    public function test_a_request_notifies_the_brand_and_acceptance_notifies_the_creator(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand);
        $creator = $this->makeInfluencer();
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 1, 'party_size_max' => 2]);

        Sanctum::actingAs($creator->user);
        $id = $this->postJson("/api/v1/invitations/{$offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->json('code');

        $this->assertSame(1, AppNotification::where('user_id', $brand->user_id)->where('url', "/requests/{$id}")->count());
        $this->assertSame(0, AppNotification::where('user_id', $creator->user_id)->count(), 'the actor is never notified');

        Sanctum::actingAs($brand->user);
        $this->postJson("/api/v1/collaborations/{$id}/accept")->assertOk();
        $this->assertSame(1, AppNotification::where('user_id', $creator->user_id)->where('url', "/bookings/{$id}")->count());

        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.url', "/bookings/{$id}");
        $this->postJson('/api/v1/notifications/read')->assertOk()->assertJsonPath('unread', 0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread', 0)->assertJsonPath('data.0.read', true);
    }
}
