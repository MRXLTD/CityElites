<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Models\InfluencerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The creator's member card, and its QR (the member code link) opening the profile. */
class MemberCardApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_creator_gets_their_card_and_its_link_opens_their_profile(): void
    {
        $creator = $this->makeInfluencer(48000);
        $creator->forceFill(['known_as' => 'Mia Travels'])->save();
        $code = $creator->user->code;

        Sanctum::actingAs($creator->user);
        $card = $this->getJson('/api/v1/me/card')->assertOk()
            ->assertJsonPath('code', $code)
            ->assertJsonPath('name', 'Mia Travels')
            ->assertJsonPath('handle', $creator->user->username)
            ->assertJsonPath('tier', 'member')
            ->assertJsonPath('tier_label', 'Member')
            ->assertJsonPath('badge', null)
            ->assertJsonPath('finish', 'standard')
            ->assertJsonPath('shimmer', 'matte')
            ->assertJsonPath('unlocked', ['finishes' => ['standard'], 'shimmers' => ['matte']])
            ->json();
        $this->assertStringEndsWith("/{$code}", $card['url']);
        $this->assertMatchesRegularExpression('/^M[A-HJ-NP-Z]{4}$/', $code);
        $this->assertMatchesRegularExpression('/^[1-9]\d{7}$/', $card['number']);
        $this->assertTrue(User::isCardNumber($card['number']));
        $this->getJson('/api/v1/me/card')->assertJsonPath('number', $card['number']); // kept for good

        // A brand scanning it: the app looks the code up, a phone camera follows the link.
        $brand = $this->makeBrand();
        Sanctum::actingAs($brand->user);
        $this->getJson("/api/v1/profiles/{$code}")->assertOk()
            ->assertJsonPath('username', $creator->user->username)
            ->assertJsonPath('can_invite', true);
        $this->actingAs($brand->user)->get(parse_url($card['url'], PHP_URL_PATH))->assertRedirect('/'.$creator->user->username);
    }

    public function test_only_creators_have_a_card_and_suspended_members_do_not_open(): void
    {
        $brand = $this->makeBrand();
        Sanctum::actingAs($brand->user);
        $this->getJson('/api/v1/me/card')->assertForbidden();

        $creator = $this->makeInfluencer();
        $creator->user->forceFill(['suspended_at' => now()])->save();
        $this->getJson("/api/v1/profiles/{$creator->user->code}")->assertForbidden()->assertJsonPath('error.code', 'profile_unavailable');
        $this->getJson('/api/v1/profiles/MZZZZ')->assertNotFound()->assertJsonPath('error.code', 'not_found')->assertJsonPath('error.message', 'This is no longer available.');
    }

    public function test_finishes_and_shimmers_unlock_with_status(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);

        // A Member has Standard and Matte only.
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'standard', 'card_shimmer' => 'matte'])->assertOk();
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'glacier'])->assertStatus(422)
            ->assertJsonPath('errors.card_finish.0', 'Glacier comes with Insider status.');
        $this->patchJson('/api/v1/me/preferences', ['card_shimmer' => 'sheen'])->assertStatus(422);
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'plaid'])->assertStatus(422);
        $this->patchJson('/api/v1/me/preferences', ['card_shimmer' => 'disco'])->assertStatus(422);

        // Club: everything up to Club, nothing of City Elite's.
        $this->rate($creator, 15, 5);
        $this->getJson('/api/v1/me/card')->assertJsonPath('tier', 'club')->assertJsonPath('tier_label', 'Club')
            ->assertJsonPath('unlocked.shimmers', ['matte', 'sheen', 'holo']);
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'sapphire', 'card_shimmer' => 'holo'])->assertOk()
            ->assertJsonPath('card_finish', 'sapphire');
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'black'])->assertStatus(422);
        $this->getJson('/api/v1/me/card')->assertJsonPath('finish', 'sapphire')->assertJsonPath('shimmer', 'holo');

        // Nobody drops back by themselves (user decision 2026-12-30), but an admin can set a lower one: the card shows Standard and Matte, the pick is kept.
        $creator->user->forceFill(['card_finish' => 'sapphire'])->save();
        Collaboration::query()->where('influencer_profile_id', $creator->id)->update(['brand_rates_creator' => false]);
        $this->getJson('/api/v1/me/card')->assertJsonPath('tier', 'club')->assertJsonPath('finish', 'sapphire');
        $creator->refresh()->forceFill(['status_override' => 'member'])->save();
        Sanctum::actingAs($creator->user->fresh());
        $this->getJson('/api/v1/me/card')->assertJsonPath('tier', 'member')
            ->assertJsonPath('finish', 'standard')->assertJsonPath('shimmer', 'matte');
        $this->assertSame('sapphire', $creator->user->fresh()->card_finish);
    }

    public function test_city_elite_prints_elite_on_the_card(): void
    {
        $creator = $this->makeInfluencer();
        $this->rate($creator, 30, 10);
        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/me/card')->assertJsonPath('tier', 'city_elite')->assertJsonPath('tier_label', 'Elite')
            ->assertJsonPath('badge.label', 'City Elite');
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'black', 'card_shimmer' => 'glitter'])->assertOk();
    }

    /** $count positive, mutually rated collaborations spread over $brands brands. */
    private function rate(InfluencerProfile $creator, int $count, int $brands): void
    {
        $owners = collect(range(1, $brands))->map(fn () => $this->makeBrand());
        for ($i = 0; $i < $count; $i++) {
            $brand = $owners[$i % $brands];
            $offer = $this->makeOffer($brand);
            Collaboration::query()->forceCreate([
                'offer_id' => $offer->id, 'brand_profile_id' => $brand->id, 'influencer_profile_id' => $creator->id,
                'status' => 'completed', 'initiated_by' => 'creator', 'brand_rates_creator' => true, 'creator_rates_brand' => true,
                'brand_rated_at' => now()->subDays(3), 'creator_rated_at' => now()->subDays(3),
            ]);
        }
    }

    public function test_the_server_and_client_list_the_same_finishes(): void
    {
        $ts = (string) file_get_contents(base_path('clients/packages/tokens/src/cardFinishes.ts'));
        preg_match_all("/name: '([a-z]+)'/", $ts, $m);
        $this->assertSame(User::CARD_FINISHES, $m[1]);
        preg_match('/cardShimmers = \\[([^\\]]+)\\]/', $ts, $s);
        $this->assertSame(User::CARD_SHIMMERS, array_map(fn ($v) => trim($v, " '"), explode(',', $s[1])));
    }

    public function test_card_is_a_reserved_username_and_an_app_page(): void
    {
        $this->assertContains('card', User::reservedUsernames());
        $this->actingAs($this->makeInfluencer()->user)->get('/card')->assertOk()->assertSee('id="root"', false);
    }

    public function test_a_profile_shows_the_known_as_name_and_their_own_below_it(): void
    {
        $creator = $this->makeInfluencer(48000);
        $creator->user->forceFill(['name' => 'Marex Kai'])->save();
        $url = "/api/v1/profiles/{$creator->user->code}";

        $creator->forceFill(['known_as' => 'DJ Marex'])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('name', 'DJ Marex')->assertJsonPath('real_name', 'Marex Kai');

        // The same name twice says nothing new.
        $creator->forceFill(['known_as' => 'marex kai '])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('real_name', null);

        $creator->forceFill(['known_as' => null])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('name', 'Marex Kai')->assertJsonPath('real_name', null);
    }
}
