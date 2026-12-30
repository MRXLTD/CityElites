<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Messaging\CollabMessage;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\ProfilePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The bell on Home, the Inbox's rows and what a brand's Home shows (user decisions 2026-12-30). */
class HomeAndBellApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
        $this->offer = $this->makeOffer($this->brand);
        $this->machine = app(CollaborationMachine::class);
    }

    private function slot(int $days)
    {
        return $this->offer->bookingSlots()->create(['starts_at' => now()->addDays($days), 'capacity' => 5]);
    }

    public function test_what_waits_stands_on_top_until_it_is_done(): void
    {
        $c = $this->machine->request($this->creator, $this->offer, $this->slot(5));

        Sanctum::actingAs($this->brand->user);
        $name = $this->creator->known_as ?: $this->creator->user->name;
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'waiting')->assertJsonCount(0, 'data')->assertJsonPath('unread', 1)
            ->assertJsonPath('waiting.0.title', "{$name} requests a spot")->assertJsonPath('waiting.0.button', 'Look at it')
            ->assertJsonPath('waiting.0.url', '/requests/'.$c->code)->assertJsonPath('waiting.0.new', true)->assertJsonPath('waiting.0.invitation', $this->offer->displayName());
        // Builds from before the bell list every update.
        $this->getJson('/api/v1/notifications', ['X-App-Version' => '0.18.1 (218)'])->assertJsonCount(1, 'data');

        // Seen, but not answered: it stays, and the bell counts nothing new.
        $this->postJson('/api/v1/notifications/read')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonCount(1, 'waiting')->assertJsonPath('waiting.0.new', false)->assertJsonPath('unread', 0);
        $this->getJson('/api/v1/inbox/summary')->assertJson(['updates' => 0, 'bookings' => 1]);

        $this->postJson("/api/v1/collaborations/{$c->code}/accept")->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'waiting')->assertJsonCount(1, 'data');
        Sanctum::actingAs($this->creator->user);
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'waiting')->assertJsonPath('data.0.type', 'v2_confirmed');
        $this->assertSame(2, AppNotification::query()->count());
    }

    public function test_the_inbox_shows_the_invitation_and_the_other_side(): void
    {
        $asked = $this->machine->request($this->creator, $this->offer, $this->slot(5));
        $booked = $this->machine->accept($this->machine->request($this->makeInfluencer(), $this->offer, $this->slot(6)), $this->brand->user);
        $over = $this->machine->request($this->makeInfluencer(), $this->offer, $this->slot(7));
        $this->machine->decline($over, $this->brand->user);
        foreach ([[$asked, $this->creator->user_id], [$booked, $this->brand->user_id], [$over, $this->brand->user_id]] as $i => [$c, $from]) {
            CollabMessage::query()->create(['collaboration_id' => $c->id, 'sender_user_id' => $from, 'body' => 'Hello', 'created_at' => now()->addMinutes($i)]);
        }

        Sanctum::actingAs($this->brand->user);
        $rows = collect($this->getJson('/api/v1/inbox')->assertOk()->json('data'))->keyBy('code');
        $this->assertSame(['requests', 'upcoming', 'past'], [$rows[$asked->code]['group'], $rows[$booked->code]['group'], $rows[$over->code]['group']]);
        $this->assertSame([false, true], [$rows[$asked->code]['last_mine'], $rows[$booked->code]['last_mine']]);
        $this->assertArrayHasKey('image_url', $rows[$asked->code]);
        $this->assertSame($asked->slot->starts_at->toIso8601String(), $rows[$asked->code]['starts_at']);
        $this->getJson('/api/v1/inbox/summary')->assertJson(['messages' => 1]);
    }

    public function test_a_brands_home_has_the_next_arrivals_and_a_few_faces(): void
    {
        foreach ([9, 3, 6] as $days) {
            $c = $this->machine->request($this->makeInfluencer(), $this->offer, $this->slot($days));
            $this->machine->accept($c, $this->brand->user);
        }
        $this->creator->forceFill(['profile_image' => 'storage/influencers/mia.webp', 'profile_completed_at' => now()])->save();

        Sanctum::actingAs($this->brand->user);
        $home = $this->getJson('/api/v1/house/desk')->assertOk()->assertJsonCount(3, 'coming')->assertJsonCount(1, 'club_faces')->json();
        $dates = array_column(array_column(array_column($home['coming'], 'booking'), 'slot'), 'starts_at');
        $this->assertSame($dates, collect($dates)->sort()->values()->all());
        $this->assertSame($home['next']['code'], $home['coming'][0]['booking']['code']);
    }

    public function test_a_brands_locations_open_as_a_list(): void
    {
        $this->brand->locations()->create(['formatted_address' => 'Rua Nova 1, Lisbon', 'address_line1' => 'Rua Nova 1', 'city' => 'Lisbon', 'latitude' => 38.7, 'longitude' => -9.1]);
        $places = $this->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk()->json('locations.places');
        $this->assertCount($this->brand->locations()->count(), $places);
        $this->assertContains('Rua Nova 1, Lisbon', array_column($places, 'address'));
    }

    public function test_photos_are_put_in_another_order(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Sanctum::actingAs($this->creator->user);
        $this->post('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('a.png', 700, 700)], ['Accept' => 'application/json'])->assertOk();
        $this->post('/api/v1/account/photos', ['photo' => UploadedFile::fake()->image('b.png', 700, 700)], ['Accept' => 'application/json'])->assertOk();
        $ids = array_column($this->post('/api/v1/account/photos', ['photo' => UploadedFile::fake()->image('c.png', 700, 700)], ['Accept' => 'application/json'])->assertOk()->json('photos'), 'id');
        $turned = [$ids[2], $ids[0], $ids[1]];
        $this->putJson('/api/v1/account/photos/order', ['ids' => $turned])->assertOk()->assertJsonPath('photos.0.id', $ids[2])->assertJsonPath('photos.0.main', true)->assertJsonPath('photos.2.id', $ids[1]);
        $this->assertSame(ProfilePhoto::query()->find($ids[2])->path, $this->creator->fresh()->profile_image);

        // Not all of them, or somebody else's: nothing changes.
        $this->putJson('/api/v1/account/photos/order', ['ids' => [$ids[0], $ids[1]]])->assertStatus(422);
        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->putJson('/api/v1/account/photos/order', ['ids' => $ids])->assertStatus(422);
        $this->assertSame($turned, ProfilePhoto::query()->where('user_id', $this->creator->user_id)->orderBy('position')->pluck('id')->all());
    }
}
