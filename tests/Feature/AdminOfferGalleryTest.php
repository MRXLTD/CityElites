<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class AdminOfferGalleryTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_admin_removes_and_adds_gallery_photos_within_the_limit(): void
    {
        Storage::fake('public');
        $offer = $this->makeOffer($this->makeBrand(), ['feature_image' => 'storage/campaigns/cover.webp', 'gallery' => ['storage/campaigns/a.webp', 'storage/campaigns/b.webp']]);
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        $form = fn (array $extra) => array_merge([
            'collaboration_type' => $offer->collaboration_type ?? 'review',
            'brand_brief' => str_repeat('Brief text here. ', 4),
            'reward_details' => ['experience' => str_repeat('Dinner for two. ', 4)],
            'min_followers' => max(5000, (int) config('app.min_followers_threshold')),
            'location_mode' => 'all',
            'platforms' => ['instagram'],
            'slots' => 3,
            'timing_mode' => 'range',
            'visit_window_start' => now()->addDay()->toDateString(),
            'visit_window_end' => now()->addDays(9)->toDateString(),
        ], $extra);
        $url = route('admin.campaigns.offers.update', [$offer->campaign_id, $offer]);

        $this->actingAs($admin)->patch($url, $form(['remove_gallery' => ['a'], 'gallery_images' => [UploadedFile::fake()->image('n.jpg', 1200, 675)]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $gallery = $offer->refresh()->gallery;
        $this->assertCount(2, $gallery);
        $this->assertSame('storage/campaigns/b.webp', $gallery[0]);
        $this->assertSame('storage/campaigns/cover.webp', $offer->feature_image);

        // Four besides the cover at most.
        $files = array_map(fn ($i) => UploadedFile::fake()->image("x$i.jpg", 1200, 675), range(1, 3));
        $this->actingAs($admin)->patch($url, $form(['gallery_images' => $files]))->assertSessionHasErrors('gallery_images');
        $this->assertCount(2, $offer->refresh()->gallery);

        $this->actingAs($admin)->get(route('admin.campaigns.offers.edit', [$offer->campaign_id, $offer]))->assertOk()->assertSee('Gallery (2 of 4');
    }

    public function test_admin_edits_rewards_never_cash(): void
    {
        Storage::fake('public');
        $offer = $this->makeOffer($this->makeBrand(), ['feature_image' => 'storage/campaigns/cover.webp']);
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();
        $form = fn (array $extra) => array_merge([
            'collaboration_type' => 'review',
            'brand_brief' => str_repeat('Brief text here. ', 4),
            'min_followers' => max(5000, (int) config('app.min_followers_threshold')),
            'location_mode' => 'all',
            'platforms' => ['instagram'],
            'slots' => 3,
            'timing_mode' => 'range',
            'visit_window_start' => now()->addDay()->toDateString(),
            'visit_window_end' => now()->addDays(9)->toDateString(),
        ], $extra);
        $url = route('admin.campaigns.offers.update', [$offer->campaign_id, $offer]);

        $this->actingAs($admin)->patch($url, $form(['reward_details' => ['cash' => str_repeat('Money. ', 5)]]))->assertSessionHasErrors('rewards');
        $this->actingAs($admin)->patch($url, $form(['reward_details' => ['product' => str_repeat('A bottle of our gin. ', 3), 'custom' => str_repeat('Agreed with the brand. ', 3), 'experience' => '']]))->assertSessionHasNoErrors();
        $this->assertSame(['product', 'custom'], array_column($offer->refresh()->rewardList(), 'type'));

        $this->actingAs($admin)->get(route('admin.campaigns.offers.edit', [$offer->campaign_id, $offer]))->assertOk()
            ->assertSee('Gift card')->assertSee('A bottle of our gin.')->assertDontSee('Cash Amount');
    }
}
