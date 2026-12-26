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
