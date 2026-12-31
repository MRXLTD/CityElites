<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\Fakes\FakeWebPushService;
use Tests\TestCase;

/** Rating, reschedule, account, profiles and chat extras restored from the original app. */
class RestoredFeaturesApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private Offer $offer;

    private InfluencerProfile $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(WebPushService::class, new FakeWebPushService);
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->creator = $this->makeInfluencer();
    }

    private function slot(array $a = []): OfferSlot
    {
        return OfferSlot::query()->create(array_merge(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2], $a));
    }

    private function confirmed(?OfferSlot $slot = null): string
    {
        $slot ??= $this->slot();
        Sanctum::actingAs($this->creator->user);
        $id = $this->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->assertCreated()->json('code');
        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$id}/accept")->assertOk();

        return $id;
    }

    public function test_rating_is_blind_until_both_sides_have_rated_and_feeds_the_profile(): void
    {
        $id = $this->confirmed($this->slot(['starts_at' => now()->addHour()]));
        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$id}/rating", ['positive' => true])->assertStatus(409);

        Collaboration::query()->where('code', $id)->update(['status' => 'completed', 'checked_in_at' => now(), 'delivered_at' => now(), 'completed_at' => now()]);
        $this->postJson("/api/v1/collaborations/{$id}/rating", ['positive' => true])->assertOk()
            ->assertJsonPath('rating.mine', true)->assertJsonPath('rating.theirs', null)->assertJsonPath('rating.revealed', false);
        $this->postJson("/api/v1/collaborations/{$id}/rating", ['positive' => false])->assertStatus(422)->assertJsonPath('error.code', 'already_rated');

        Sanctum::actingAs($this->brand->user);
        $this->getJson("/api/v1/collaborations/{$id}")->assertJsonPath('rating.theirs', null)->assertJsonPath('available_actions', fn ($a) => in_array('rate', $a, true));
        $this->postJson("/api/v1/collaborations/{$id}/rating", ['positive' => true])->assertOk()
            ->assertJsonPath('rating.theirs', true)->assertJsonPath('rating.revealed', true);

        $this->getJson('/api/v1/profiles/'.$this->creator->user->username)->assertOk()
            ->assertJsonPath('type', 'influencer')->assertJsonPath('standing.rated', 1)->assertJsonPath('standing.score', 100)->assertJsonPath('can_invite', true);
    }

    public function test_reschedule_needs_the_other_side_and_moves_the_booking(): void
    {
        $first = $this->slot();
        $other = $this->slot(['starts_at' => now()->addDays(5)]);
        $id = $this->confirmed($first);

        Sanctum::actingAs($this->creator->user);
        $this->getJson("/api/v1/collaborations/{$id}")->assertJsonPath('reschedule_options.0.id', $other->id);
        $this->postJson("/api/v1/collaborations/{$id}/reschedule", ['slot_id' => $first->id])->assertStatus(422);
        $this->postJson("/api/v1/collaborations/{$id}/reschedule", ['slot_id' => $other->id])->assertOk()
            ->assertJsonPath('reschedule.slot_id', $other->id)->assertJsonPath('reschedule.by_me', true)
            ->assertJsonPath('available_actions', fn ($a) => in_array('withdraw_reschedule', $a, true));
        $this->postJson("/api/v1/collaborations/{$id}/reschedule/accept")->assertForbidden();

        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$id}/reschedule/accept")->assertOk()
            ->assertJsonPath('slot.id', $other->id)->assertJsonPath('reschedule', null);

        Sanctum::actingAs($this->creator->user);
        // It leads to the conversation, where the change stands and there may be something to write (user decision 2026-12-30).
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.title', fn ($t) => str_contains($t, 'accepted the new date'))
            ->assertJsonPath('data.0.url', "/inbox/{$id}");
    }

    public function test_a_declined_reschedule_keeps_the_original_date(): void
    {
        $first = $this->slot();
        $other = $this->slot(['starts_at' => now()->addDays(5)]);
        $id = $this->confirmed($first);
        Sanctum::actingAs($this->brand->user);
        $this->postJson("/api/v1/collaborations/{$id}/reschedule", ['slot_id' => $other->id])->assertOk();
        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/collaborations/{$id}/reschedule/decline")->assertOk()->assertJsonPath('slot.id', $first->id)->assertJsonPath('reschedule', null);
    }

    public function test_account_details_username_socials_and_photo(): void
    {
        Storage::fake('public');
        $u = $this->creator->user;
        Sanctum::actingAs($u);

        // Members cannot change their username (user decision 2026-12-18).
        $before = $u->username;
        $this->patchJson('/api/v1/account', ['name' => 'Mia F', 'known_as' => 'Mia Eats', 'username' => '@Mia-Eats'])->assertOk()
            ->assertJsonPath('known_as', 'Mia Eats')->assertJsonPath('user.username', $before);

        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => '@mia', 'following_count' => 12000]]])->assertOk()
            ->assertJsonPath('socials.0.username', 'mia')->assertJsonCount(1, 'socials');
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'myspace', 'username' => 'x', 'following_count' => 1]]])->assertStatus(422);

        $this->post('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 800, 600)], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('user.image_url', fn ($url) => is_string($url) && str_contains($url, 'influencers/'));
    }

    /** The big photo at the top of a profile (user decision 2026-12-26). */
    public function test_a_profile_has_a_larger_copy_of_a_large_photo(): void
    {
        Storage::fake('public');
        $user = $this->creator->user;
        Sanctum::actingAs($user);
        $side = fn (string $url) => getimagesizefromstring(Storage::disk('public')->get(Str::after($url, 'storage/')))[0];
        foreach ([[2400, 1800, 1200], [900, 1100, 900], [400, 400, 500]] as [$width, $height, $largest]) {
            $this->post('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('me.jpg', $width, $height)], ['Accept' => 'application/json'])->assertOk();
            $profile = $this->getJson('/api/v1/profiles/'.$user->username)->assertOk()->json();
            $this->assertSame([500, $largest], [$side($profile['image_url']), $side($profile['photo_url'])]);
            $this->assertSame($largest === 500, $profile['image_url'] === $profile['photo_url']);
        }
        $this->creator->refresh()->forceFill(['profile_image' => null])->save();
        $this->getJson('/api/v1/profiles/'.$user->username)->assertOk()->assertJsonPath('photo_url', null);
    }

    public function test_brands_edit_business_details_with_a_plus_phone(): void
    {
        Sanctum::actingAs($this->brand->user);
        $this->patchJson('/api/v1/account', ['business_name' => 'Harbour', 'contact_name' => 'Ana', 'contact_phone' => '+351 912 345 678'])->assertOk()
            ->assertJsonPath('business_name', 'Harbour')->assertJsonPath('contact_phone', '+351912345678');
        $this->patchJson('/api/v1/account', ['contact_phone' => '912345678'])->assertStatus(422);
        // Only what a creator could still ask for is listed: it needs a date ahead.
        $this->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk()->assertJsonPath('open_invitations', 0);
        OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->subDays(2), 'capacity' => 1, 'party_size_max' => 1]);
        OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(2), 'capacity' => 1, 'party_size_max' => 1]);
        $this->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk()->assertJsonPath('type', 'brand')->assertJsonPath('can_invite', false)
            // The profile card's details: locations, open invitations.
            ->assertJsonPath('locations.count', $this->brand->locations()->count())
            ->assertJsonPath('open_invitations', 1)
            // The next date ahead, not the first one it ever had.
            ->assertJsonPath('items.0.date', fn ($d) => now()->lt($d))->assertJsonPath('items.0.any_time', false)
            ->assertJsonPath('audience', null);

        // A creator's card shows their audience: every platform added up.
        $this->creator->socials()->delete();
        $this->creator->socials()->forceCreate(['platform' => 'instagram', 'username' => 'me', 'following_count' => 48000]);
        $this->creator->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'me', 'following_count' => 120000]);
        $this->getJson('/api/v1/profiles/'.$this->creator->user->username)->assertOk()->assertJsonPath('audience', 168000)->assertJsonPath('locations', null);
    }

    public function test_email_change_sends_a_code_and_delete_needs_the_password(): void
    {
        Mail::fake();
        $u = $this->creator->user;
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/account/email', ['email' => $this->brand->user->email])->assertStatus(422);
        $this->postJson('/api/v1/account/email', ['email' => 'new@example.test'])->assertOk()->assertJsonPath('pending_email', 'new@example.test');
        $this->postJson('/api/v1/account/email/verify', ['code' => '000000'])->assertStatus(422);

        $this->postJson('/api/v1/account/delete', ['password' => 'wrong'])->assertStatus(422);
        $this->assertNotNull($u->fresh());
        $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertOk();
        $this->assertNull($u->fresh());
    }

    public function test_past_collaborations_come_in_pages_of_nine(): void
    {
        $brand = $this->makeBrand();
        $creator = $this->makeInfluencer();
        foreach (range(1, 11) as $n) {
            $offer = $this->makeOffer($brand);
            $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 1, 'party_size_max' => 1]);
            $c = app(CollaborationMachine::class)->request($creator, $offer, $slot);
            $c->forceFill(['status' => 'completed', 'completed_at' => now()->subDays($n)])->save();
        }
        $url = '/api/v1/profiles/'.$creator->user->username;
        $this->getJson($url)->assertOk()->assertJsonCount(9, 'items')->assertJsonPath('pages', 2);
        $this->getJson($url.'?page=2')->assertJsonCount(2, 'items');
        $this->getJson('/api/v1/profiles/'.$brand->user->username.'?page=2')->assertJsonCount(2, 'items')->assertJsonPath('pages', 2);
    }

    public function test_profiles_are_public_and_hide_suspended_accounts(): void
    {
        $this->getJson('/api/v1/profiles/'.$this->creator->user->username)->assertOk()
            ->assertJsonPath('is_me', false)->assertJsonPath('can_invite', false);
        Sanctum::actingAs($this->brand->user);
        $this->creator->user->forceFill(['suspended_at' => now()])->save();
        $this->getJson('/api/v1/profiles/'.$this->creator->user->username)->assertForbidden()->assertJsonPath('error.code', 'profile_unavailable');
    }

    public function test_chat_takes_locations_and_files_and_shows_booking_events(): void
    {
        Storage::fake('local');
        $id = $this->confirmed();
        Sanctum::actingAs($this->creator->user);

        $this->postJson("/api/v1/collaborations/{$id}/messages", ['lat' => 38.7, 'lng' => -9.14])->assertCreated()->assertJsonPath('location.lat', 38.7);
        $this->post("/api/v1/collaborations/{$id}/messages", ['file' => UploadedFile::fake()->create('brief.pdf', 40, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('file.name', 'brief.pdf');
        $this->post("/api/v1/collaborations/{$id}/messages", ['file' => UploadedFile::fake()->create('run.exe', 4, 'application/x-msdownload')], ['Accept' => 'application/json'])->assertStatus(422);

        $thread = $this->getJson("/api/v1/collaborations/{$id}/thread")->assertOk()->json();
        $types = array_column($thread['events'], 'type');
        $this->assertContains('confirmed', $types);
        $this->assertArrayHasKey('available_actions', $thread);
    }

    public function test_a_brand_may_invite_whoever_could_not_ask_themselves(): void
    {
        $slot = $this->slot();
        $this->offer->forceFill(['min_status' => 'city_elite', 'allow_ineligible_to_apply' => false])->save();
        Sanctum::actingAs($this->creator->user);
        $this->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $slot->id])->assertStatus(422);
        $this->getJson('/api/v1/invitations/'.$this->offer->code)->assertJsonPath('eligibility.may_request', false);

        Sanctum::actingAs($this->brand->user);
        $code = $this->postJson("/api/v1/house/invitations/{$this->offer->code}/invite", ['username' => $this->creator->user->username, 'slot_id' => $slot->id])->assertCreated()->json('code');

        Sanctum::actingAs($this->creator->user);
        $this->getJson('/api/v1/invitations/'.$this->offer->code)->assertOk()->assertJsonPath('my_collaboration.by_brand', true);
        $this->postJson("/api/v1/collaborations/{$code}/accept")->assertOk()->assertJsonPath('status', 'confirmed');
    }

    public function test_a_brand_invites_a_creator_from_their_profile(): void
    {
        $slot = $this->slot();
        Sanctum::actingAs($this->brand->user);
        $id = $this->postJson("/api/v1/house/invitations/{$this->offer->code}/invite", ['username' => $this->creator->user->username, 'slot_id' => $slot->id])
            ->assertCreated()->assertJsonPath('status', 'requested')->json('code');

        $other = $this->makeBrand();
        Sanctum::actingAs($other->user);
        $this->postJson("/api/v1/house/invitations/{$this->offer->code}/invite", ['username' => $this->creator->user->username])->assertNotFound();

        Sanctum::actingAs($this->creator->user);
        $this->getJson("/api/v1/collaborations/{$id}")->assertJsonPath('available_actions', fn ($a) => in_array('accept', $a, true));
        $this->getJson('/api/v1/notifications')->assertJsonPath('waiting.0.title', fn ($t) => str_contains($t, 'invites you'));
    }
}
