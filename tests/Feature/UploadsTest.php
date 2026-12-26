<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Removal;
use App\Models\AppNotification;
use App\Models\User;
use App\Services\Uploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Photos and files go with what they belonged to (user decision 2026-12-26). */
class UploadsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Http::fake();
    }

    /** A file on the disk, and how the database names it. */
    private function photo(string $file, int $hoursOld = 100): string
    {
        Storage::disk('public')->put($file, 'x');
        touch(Storage::disk('public')->path($file), now()->subHours($hoursOld)->getTimestamp());

        return 'storage/'.$file;
    }

    /** @param list<string> $files */
    private function assertLeft(array $files): void
    {
        $left = array_values(array_filter(Storage::disk('public')->allFiles(), fn (string $f) => $f !== '.gitignore'));
        sort($files);
        sort($left);
        $this->assertSame($files, $left);
    }

    public function test_a_new_profile_photo_takes_the_old_ones_place(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);
        $this->postJson('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 900, 900)])->assertOk();
        $first = $creator->fresh()->profile_image;
        $this->assertCount(2, Storage::disk('public')->files('influencers'), 'the usual size and the large one');

        $this->postJson('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('b.jpg', 900, 900)])->assertOk();
        $second = substr((string) $creator->fresh()->profile_image, strlen('storage/'));
        $this->assertNotSame($first, 'storage/'.$second);
        $this->assertLeft([$second, str_replace('.webp', '-large.webp', $second)]);
    }

    private function send(string $to, array $data): TestResponse
    {
        return $this->post('/api/v1/account/'.$to, $data, ['Accept' => 'application/json']);
    }

    private function picture(int $width = 900, int $height = 900): UploadedFile
    {
        return UploadedFile::fake()->image('a.jpg', $width, $height);
    }

    public function test_a_photo_can_be_framed_again_from_the_whole_picture(): void
    {
        $creator = $this->makeInfluencer();
        $files = fn () => Storage::disk('local')->files('photo-originals/influencers');
        Sanctum::actingAs($creator->user);
        $frame = ['x' => 0.25, 'y' => 0, 'width' => 0.5, 'height' => 1];
        $id = $this->send('photo', ['photo' => $this->picture(), 'original' => $this->picture(3000, 1500), 'frame' => $frame])
            ->assertOk()->assertJsonCount(1, 'photos')->assertJsonPath('photos.0.main', true)->assertJsonPath('photos.0.frame', $frame)->json('photos.0.id');
        $whole = $files();
        $this->assertCount(1, $whole);
        $this->assertSame([2400, 1200], array_slice(getimagesize(Storage::disk('local')->path($whole[0])), 0, 2));
        $this->get("/api/v1/account/photos/{$id}/original")->assertOk()->assertHeader('Content-Type', 'image/webp');

        // Another part of the same picture.
        $this->send("photos/{$id}", ['photo' => $this->picture(), 'reframed' => '1', 'frame' => ['x' => 0, 'y' => 0, 'width' => 0.4, 'height' => 0.8]])
            ->assertOk()->assertJsonPath('photos.0.frame.width', 0.4)->assertJsonPath('photos.0.id', $id);
        $this->assertSame($whole, $files());
        $this->assertCount(2, Storage::disk('public')->files('influencers'));

        // A new picture without the whole of it (older builds, the admin): nothing of the old one stays.
        $this->send('photo', ['photo' => $this->picture()])->assertOk()->assertJsonPath('photos.0.frame', null);
        $this->assertSame([], $files());
        // Framed again all the same: what was shown until now is the whole of it.
        $this->send("photos/{$id}", ['photo' => $this->picture(600, 600), 'reframed' => '1', 'frame' => $frame])->assertOk();
        $this->assertCount(1, $files());
        $this->assertSame([900, 900], array_slice(getimagesize(Storage::disk('local')->path($files()[0])), 0, 2));
        $this->travel(3)->days();
        $this->assertSame([], Uploads::sweep());

        // Nobody else gets at it.
        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->get("/api/v1/account/photos/{$id}/original", ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson("/api/v1/account/photos/{$id}")->assertNotFound();
        $this->postJson("/api/v1/account/photos/{$id}/main")->assertNotFound();
        $this->send("photos/{$id}", ['photo' => $this->picture()])->assertNotFound();
        $creator->fresh()->forceFill(['profile_image' => null])->save();
        $this->assertSame([], $files());
    }

    public function test_a_profile_has_up_to_five_photos_and_one_of_them_is_the_main_one(): void
    {
        $brand = $this->makeBrand();
        Sanctum::actingAs($brand->user);
        foreach (range(1, 5) as $n) {
            $ids = $this->send('photos', ['photo' => $this->picture(), 'original' => $this->picture(1000, 1500)])->assertOk()->assertJsonCount($n, 'photos')->json('photos.*.id');
        }
        $this->send('photos', ['photo' => $this->picture()])->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertCount(10, Storage::disk('public')->files('brands'));

        // The main one is what every list shows.
        $third = $this->getJson('/api/v1/account')->json('photos.2.image_url');
        $this->postJson("/api/v1/account/photos/{$ids[2]}/main")->assertOk()->assertJsonPath('photos.0.id', $ids[2])->assertJsonPath('photos.1.id', $ids[0])->assertJsonPath('photos.4.id', $ids[4]);
        $this->assertSame($third, $brand->fresh()->profileImageUrl());
        $this->getJson('/api/v1/profiles/'.$brand->user->username)->assertJsonCount(5, 'photos')->assertJsonPath('photos.0.image_url', $third)->assertJsonPath('image_url', $third);
        $this->assertCount(10, Storage::disk('public')->files('brands'));

        // Without it, the next one takes its place; the last one stays.
        $this->deleteJson("/api/v1/account/photos/{$ids[2]}")->assertOk()->assertJsonPath('photos.0.id', $ids[0])->assertJsonPath('photos.0.main', true);
        $this->assertSame($this->getJson('/api/v1/account')->json('photos.0.image_url'), $brand->fresh()->profileImageUrl());
        $this->assertCount(8, Storage::disk('public')->files('brands'));
        foreach ([$ids[0], $ids[1], $ids[3]] as $id) {
            $this->deleteJson("/api/v1/account/photos/{$id}")->assertOk();
        }
        $this->deleteJson("/api/v1/account/photos/{$ids[4]}")->assertStatus(422);
        $this->assertCount(2, Storage::disk('public')->files('brands'));
        $this->assertCount(1, Storage::disk('local')->files('photo-originals/brands'));
    }

    public function test_the_whole_picture_goes_with_the_account(): void
    {
        $brand = $this->makeBrand();
        Sanctum::actingAs($brand->user);
        $this->post('/api/v1/account/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 900, 900), 'original' => UploadedFile::fake()->image('whole.jpg', 1000, 1500)], ['Accept' => 'application/json'])->assertOk();
        $this->send('photos', ['photo' => $this->picture(), 'original' => $this->picture()])->assertOk();
        $this->assertCount(2, Storage::disk('local')->files('photo-originals/brands'));
        app(Removal::class)->user($brand->user->fresh(), how: 'member');
        $this->assertSame([], Storage::disk('local')->files('photo-originals/brands'));
        $this->assertLeft([]);
    }

    public function test_photos_leave_with_their_invitation_or_when_taken_out_of_it(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand, ['feature_image' => $this->photo('campaigns/a.webp'), 'gallery' => [$this->photo('campaigns/b.webp'), $this->photo('campaigns/c.webp')]]);
        // Another invitation with the same file: it stays for that one.
        $other = $this->makeOffer($brand, ['feature_image' => 'storage/campaigns/a.webp']);

        $offer->update(['gallery' => ['storage/campaigns/c.webp']]);
        $this->assertLeft(['campaigns/a.webp', 'campaigns/c.webp']);
        // Another order takes nothing away.
        $offer->update(['feature_image' => 'storage/campaigns/c.webp', 'gallery' => ['storage/campaigns/a.webp']]);
        $this->assertLeft(['campaigns/a.webp', 'campaigns/c.webp']);

        app(Removal::class)->offer($offer->fresh(), User::factory()->create(['account_type' => 'admin']));
        $this->assertLeft(['campaigns/a.webp']);
        app(Removal::class)->offer($other->fresh(), User::factory()->create(['account_type' => 'admin']));
        $this->assertLeft([]);
    }

    public function test_an_account_takes_all_its_photos_along(): void
    {
        $brand = $this->makeBrand();
        $brand->update(['profile_image' => $this->photo('brands/me.webp')]);
        $this->photo('brands/me-large.webp');
        $this->makeOffer($brand, ['feature_image' => $this->photo('campaigns/a.webp'), 'gallery' => [$this->photo('campaigns/b.webp')]]);
        $creator = $this->makeInfluencer();
        $creator->update(['profile_image' => $this->photo('influencers/other.webp')]);
        AppNotification::query()->forceCreate(['user_id' => $creator->user_id, 'type' => 'support_reply', 'title' => 'Hello', 'image_url' => asset('storage/brands/me.webp')]);

        app(Removal::class)->user($brand->user, how: 'member');
        $this->assertLeft(['influencers/other.webp']);
        $this->assertNull(AppNotification::query()->where('user_id', $creator->user_id)->where('title', 'Hello')->value('image_url'));

        app(Removal::class)->user($creator->user, how: 'member');
        $this->assertLeft([]);
    }

    public function test_a_photo_taken_out_again_has_to_be_added_again(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->makeOffer($brand, ['feature_image' => $this->photo('campaigns/a.webp')]);
        Sanctum::actingAs($brand->user);
        $token = $this->postJson('/api/v1/house/covers', ['image' => UploadedFile::fake()->image('new.jpg', 1200, 675)])->assertOk()->json('cover');
        $url = "/api/v1/house/invitations/{$offer->code}/images";
        $this->putJson($url, ['images' => ['a', $token]])->assertOk();
        $this->putJson($url, ['images' => ['a']])->assertOk();
        $this->assertLeft(['campaigns/a.webp']);
        $this->putJson($url, ['images' => ['a', $token]])->assertStatus(422);
    }

    public function test_the_daily_check_takes_what_nothing_uses(): void
    {
        $brand = $this->makeBrand();
        $brand->update(['profile_image' => $this->photo('brands/me.webp')]);
        $this->photo('brands/me-large.webp');
        $this->makeOffer($brand, ['feature_image' => $this->photo('campaigns/a.webp'), 'gallery' => [$this->photo('campaigns/b.webp')]]);
        $this->photo('campaigns/never-published.webp');
        $this->photo('campaigns/just-added.webp', 3);
        $this->photo('elsewhere/not-ours.webp');
        Storage::disk('local')->put('chat/9/gone.pdf', 'x');
        touch(Storage::disk('local')->path('chat/9/gone.pdf'), now()->subDays(5)->getTimestamp());

        $this->assertSame(['campaigns' => 1, 'chat' => 1], Uploads::sweep());
        $this->assertLeft(['brands/me.webp', 'brands/me-large.webp', 'campaigns/a.webp', 'campaigns/b.webp', 'campaigns/just-added.webp', 'elsewhere/not-ours.webp']);
        $this->assertSame([], Storage::disk('local')->files('chat/9'));
    }

    public function test_too_many_at_once_are_left_alone(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->photo("campaigns/{$i}.webp");
        }
        try {
            Uploads::sweep();
            $this->fail('It says so.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('campaigns (30 of 30)', $e->getMessage());
        }
        $this->assertCount(30, Storage::disk('public')->files('campaigns'));
        $this->assertSame(['campaigns' => 30], Uploads::sweep(sure: true));
    }
}
