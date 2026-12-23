<?php

namespace Tests\Feature\Api;

use App\Models\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class NotificationSubjectTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_rows_show_the_members_current_name_and_photo(): void
    {
        $brand = $this->makeBrand();
        $creator = $this->makeInfluencer();
        $creator->forceFill(['known_as' => 'Marex Kai', 'profile_image' => 'storage/influencers/old.webp'])->save();
        $creatorUser = $creator->user->fresh();

        AppNotification::send($brand->user, 'v2_requested', 'Marex Kai requested a spot', 'Tasting', '/requests', $creator->profileImageUrl(), $creatorUser);
        // A sender that only passes the photo: it still identifies the member.
        AppNotification::send($brand->user, 'v2_confirmed', 'Marex Kai', 'Hi', '/requests', $creator->profileImageUrl());
        // A row about nobody keeps what it was sent with.
        AppNotification::send($brand->user, 'v2_reminder', 'Visit reminder', 'Tomorrow');

        $creator->forceFill(['known_as' => 'DJ Marex Kai', 'profile_image' => 'storage/influencers/new.webp'])->save();

        Sanctum::actingAs($brand->user);
        $rows = collect($this->getJson('/api/v1/notifications')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame('DJ Marex Kai requested a spot', $rows['v2_requested']['title']);
        $this->assertStringEndsWith('storage/influencers/new.webp', $rows['v2_requested']['image_url']);
        $this->assertSame('DJ Marex Kai', $rows['v2_requested']['subject']['name']);
        // Two lines (user decision 2026-12-19): the member, then what happened.
        $this->assertSame('DJ Marex Kai', $rows['v2_requested']['headline']);
        $this->assertSame('requested a spot', $rows['v2_requested']['action']);
        $this->assertNull($rows['v2_confirmed']['action']);
        $this->assertSame('Visit reminder', $rows['v2_reminder']['headline']);
        $this->assertNull($rows['v2_reminder']['action']);
        $this->assertSame('DJ Marex Kai', $rows['v2_confirmed']['title']);
        $this->assertStringEndsWith('new.webp', $rows['v2_confirmed']['image_url']);
        $this->assertSame('Visit reminder', $rows['v2_reminder']['title']);
        $this->assertNull($rows['v2_reminder']['subject']);

        // Removing the photo shows initials, never the old picture.
        $creator->forceFill(['profile_image' => null])->save();
        $this->assertNull(collect($this->getJson('/api/v1/notifications')->json('data'))->firstWhere('type', 'v2_requested')['image_url']);
    }

    public function test_existing_rows_are_matched_to_their_member(): void
    {
        $brand = $this->makeBrand();
        $creator = $this->makeInfluencer();
        $creator->user->forceFill(['name' => 'Marex Kai'])->save();
        $this->makeApplication($this->makeOffer($brand), $creator);
        $creator->forceFill(['known_as' => 'DJ Marex Kai'])->save();
        $stranger = $this->makeInfluencer();
        $stranger->user->forceFill(['name' => 'Marex'])->save();

        $id = DB::table('app_notifications')->insertGetId(['user_id' => $brand->user_id, 'type' => 'v2_confirmed', 'title' => 'Marex Kai', 'body' => 'Hi', 'url' => '/inbox', 'image_url' => 'https://x/old.webp', 'created_at' => now(), 'updated_at' => now()]);
        $none = DB::table('app_notifications')->insertGetId(['user_id' => $brand->user_id, 'type' => 'visit_reminder', 'title' => 'Visit tomorrow', 'url' => '/bookings', 'created_at' => now(), 'updated_at' => now()]);

        $migration = require database_path('migrations/2026_11_21_110000_add_notification_subject.php');
        $migration->down();
        $migration->up();

        $row = DB::table('app_notifications')->find($id);
        $this->assertSame($creator->user_id, (int) $row->subject_user_id);
        $this->assertSame('Marex Kai', $row->subject_name);
        $this->assertNull(DB::table('app_notifications')->find($none)->subject_user_id);

        Sanctum::actingAs($brand->user);
        $this->assertSame('DJ Marex Kai', collect($this->getJson('/api/v1/notifications')->json('data'))->firstWhere('type', 'v2_confirmed')['title']);
    }
}
