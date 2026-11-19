<?php

namespace Tests\Feature\Api;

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
            ->assertJsonPath('badge', null)
            ->assertJsonPath('finish', 'lime')
            ->assertJsonPath('shimmer', 'sheen')
            ->json();
        $this->assertStringEndsWith("/{$code}", $card['url']);
        $this->assertMatchesRegularExpression('/^M[A-HJ-NP-Z]{4}$/', $code);
        $this->assertMatchesRegularExpression('/^[1-9]\d{11}$/', $card['number']);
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
        $this->getJson("/api/v1/profiles/{$creator->user->code}")->assertNotFound();
        $this->getJson('/api/v1/profiles/MZZZZ')->assertNotFound();
    }

    public function test_members_choose_a_finish_and_shimmer(): void
    {
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'champagne', 'card_shimmer' => 'holo'])->assertOk()
            ->assertJsonPath('card_finish', 'champagne')->assertJsonPath('card_shimmer', 'holo');
        $this->getJson('/api/v1/me/card')->assertJsonPath('finish', 'champagne')->assertJsonPath('shimmer', 'holo');
        $this->patchJson('/api/v1/me/preferences', ['card_finish' => 'plaid'])->assertStatus(422);
        $this->patchJson('/api/v1/me/preferences', ['card_shimmer' => 'disco'])->assertStatus(422);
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
}
