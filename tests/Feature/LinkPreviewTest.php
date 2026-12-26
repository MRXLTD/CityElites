<?php

namespace Tests\Feature;

use App\Domain\Collaboration\OfferSlot;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** What a link to us looks like where it is shared (user decision 2026-12-25), and never more than a guest may see. */
class LinkPreviewTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private const PHOTO = 'gfx/images/testing-share.webp';

    protected function setUp(): void
    {
        parent::setUp();
        $picture = imagecreatetruecolor(1600, 900);
        imagewebp($picture, public_path(self::PHOTO));
        config(['app.name' => 'Test Club', 'app.slogan' => 'A line about us.']);
    }

    protected function tearDown(): void
    {
        @unlink(public_path(self::PHOTO));
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function tags(string $path): array
    {
        preg_match_all('/<meta (?:property|name)="([^"]+)" content="([^"]*)" \/>/', (string) $this->get($path)->getContent(), $found);

        return array_map('html_entity_decode', array_combine($found[1], $found[2]));
    }

    private function creator(): InfluencerProfile
    {
        $p = $this->makeInfluencer();
        $p->forceFill(['known_as' => 'Mia "M" Holt', 'profile_image' => self::PHOTO])->save();
        foreach (['Lisbon', 'Porto'] as $i => $city) {
            $p->locations()->forceCreate(['location_id' => DB::table('locations')->insertGetId(['name' => $city, 'country' => 'Portugal', 'country_code' => 'PT']), 'sort_order' => $i]);
        }

        return $p->fresh();
    }

    private function invitation(BrandProfile $brand): Offer
    {
        $offer = $this->makeOffer($brand, ['name' => 'Chef’s table', 'feature_image' => self::PHOTO]);
        OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 1, 'party_size_max' => 2]);

        return $offer->fresh();
    }

    public function test_a_profile_shows_photo_name_and_cities(): void
    {
        $mia = $this->creator();
        $tags = $this->tags('/'.$mia->user->username);
        $this->assertSame(['Mia "M" Holt', 'Lisbon · Porto', 'Lisbon · Porto', 'profile', 'summary', 'Test Club', '500'], [$tags['og:title'], $tags['og:description'], $tags['description'], $tags['og:type'], $tags['twitter:card'], $tags['og:site_name'], $tags['og:image:width']]);
        $this->assertStringContainsString("/share/{$mia->user->code}.jpg?v=", $tags['og:image']);
        $answer = $this->get(parse_url($tags['og:image'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($answer->getContent());
        $this->assertSame([500, 500, IMAGETYPE_JPEG], array_slice($size, 0, 3));
    }

    public function test_an_invitation_shows_cover_title_and_brand(): void
    {
        $brand = $this->makeBrand();
        $offer = $this->invitation($brand);
        $tags = $this->tags('/discover/'.$offer->code);
        $this->assertSame(['Chef’s table', $brand->business_name, 'summary_large_image', '1200', '630'], [$tags['og:title'], $tags['og:description'], $tags['twitter:card'], $tags['og:image:width'], $tags['og:image:height']]);
        $size = getimagesizefromstring($this->get("/share/{$offer->code}.jpg")->assertOk()->getContent());
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
    }

    public function test_every_other_page_shows_the_logo_and_the_slogan(): void
    {
        foreach (['/', '/download', '/login', '/nobody-with-that-name', '/discover/EZZZZ'] as $path) {
            $tags = $this->tags($path);
            $this->assertSame(['Test Club', 'A line about us.', 'website'], [$tags['og:title'], $tags['og:description'], $tags['og:type']], $path);
            $this->assertStringEndsWith('/gfx/images/share.png', $tags['og:image']);
        }
        $size = getimagesize(public_path('gfx/images/share.png'));
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
    }

    public function test_nothing_a_guest_may_not_see_is_in_a_preview(): void
    {
        $mia = $this->creator();
        $brand = $this->makeBrand();
        $brand->forceFill(['profile_image' => self::PHOTO])->save();
        $offer = $this->invitation($brand);
        $hidden = function (string $path, string $code) {
            $this->assertSame('Test Club', $this->tags($path)['og:title'], $path);
            $this->get("/share/{$code}.jpg")->assertRedirect('/gfx/images/share.png');
        };
        foreach ([['guests_see_profile' => false], ['guests_see_profile' => true, 'suspended_at' => now()], ['suspended_at' => null, 'paused_at' => now()]] as $change) {
            $mia->user->forceFill($change)->save();
            $hidden('/'.$mia->user->username, $mia->user->code);
        }
        $brand->forceFill(['approved_at' => null])->save();
        $hidden('/'.$brand->user->username, $brand->user->code);
        $offer->campaign->forceFill(['status' => 'inactive'])->save();
        $hidden('/discover/'.$offer->code, $offer->code);
        $this->get('/share/nothing.jpg')->assertDontSee('JFIF');
    }
}
