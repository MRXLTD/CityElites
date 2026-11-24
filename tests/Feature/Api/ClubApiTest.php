<?php

namespace Tests\Feature\Api;

use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The Club: the creators a brand can meet, search and invite. */
class ClubApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function member(string $knownAs, int $followers, array $extra = []): InfluencerProfile
    {
        $p = $this->makeInfluencer($followers);
        $p->forceFill(['known_as' => $knownAs])->save();
        $p->user->forceFill(['account_status' => 2])->save();

        return $p->fresh();
    }

    public function test_brands_see_approved_members_by_audience_with_their_standing(): void
    {
        $mia = $this->member('Mia Travels', 120000);
        $leo = $this->member('Leo Eats', 9000);
        $pending = $this->makeInfluencer(900000); // email-verified only, not yet approved
        $pending->user->forceFill(['account_status' => 1])->save();
        $suspended = $this->member('Gone Away', 500000);
        $suspended->user->forceFill(['suspended_at' => now()])->save();
        $unfinished = $this->member('Half Done', 300000);
        $unfinished->forceFill(['profile_completed_at' => null])->save();

        Sanctum::actingAs($this->makeBrand()->user);
        $this->getJson('/api/v1/house/club')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Mia Travels')
            ->assertJsonPath('data.0.audience', 120000)
            ->assertJsonPath('data.0.username', $mia->user->username)
            ->assertJsonPath('data.0.standing.badge', null)
            ->assertJsonPath('data.1.name', 'Leo Eats');
        $this->getJson('/api/v1/house/club?sort=newest')->assertJsonPath('data.0.name', 'Leo Eats');
        $this->assertNotNull($pending);

        // The audience is every platform added up: Leo's three mid-size accounts outrank one big one.
        $leo->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'leo', 'following_count' => 70000]);
        $leo->socials()->forceCreate(['platform' => 'youtube', 'username' => 'leo', 'following_count' => 60000]);
        $this->getJson('/api/v1/house/club')->assertJsonPath('data.0.name', 'Leo Eats')->assertJsonPath('data.0.audience', 139000);
        $this->getJson('/api/v1/house/club?min_audience=130000')->assertJsonPath('meta.total', 1);
    }

    public function test_search_and_filters(): void
    {
        $mia = $this->member('Mia Travels', 120000);
        $leo = $this->member('Leo Eats', 9000);
        $leo->socials()->forceCreate(['platform' => 'tiktok', 'username' => 'leotok', 'following_count' => 4000]);

        $food = ContentNiche::query()->create(['name' => 'Food Test', 'slug' => 'food-test', 'sort_order' => 99]);
        $leo->niches()->create(['content_niche_id' => $food->id]);
        $lisbon = Location::query()->create(['name' => 'Lisbon', 'country' => 'Portugal', 'country_code' => 'PT', 'latitude' => 38.7, 'longitude' => -9.1, 'provider' => 'test', 'external_id' => 'club-test-1']);
        $mia->locations()->create(['location_id' => $lisbon->id, 'sort_order' => 0]);

        Sanctum::actingAs($this->makeBrand()->user);
        $names = fn (string $query) => collect($this->getJson('/api/v1/house/club?'.$query)->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Leo Eats'], $names('q=leo'));
        $this->assertSame(['Mia Travels'], $names('q='.$mia->user->username));
        $this->assertSame([], $names('q=%25%25'));
        $this->assertSame(['Leo Eats'], $names("niche={$food->id}"));
        $this->assertSame(['Mia Travels'], $names('city=lis'));
        $this->assertSame('Lisbon', $this->getJson('/api/v1/house/club?city=lis')->json('data.0.city'));
        $this->assertSame(['Leo Eats'], $names('platform=tiktok'));
        $this->assertSame(['Mia Travels'], $names('min_audience=50000'));
        $this->getJson('/api/v1/house/club?platform=myspace')->assertStatus(422);
    }

    public function test_only_brands_enter_the_club(): void
    {
        $this->assertContains('club', User::reservedUsernames());
        $this->actingAs($this->makeBrand()->user)->get('/club')->assertOk()->assertSee('id="root"', false);

        Sanctum::actingAs($this->member('Mia Travels', 120000)->user);
        $this->getJson('/api/v1/house/club')->assertForbidden();
    }
}
