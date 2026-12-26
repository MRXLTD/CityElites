<?php

namespace Tests\Feature;

use App\Domain\Collaboration\BrandLevel;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Brands' membership levels: names and requirements an admin can change without touching any brand. */
class BrandLevelsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private BrandProfile $brand;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.brand_statuses' => true]);
        $this->brand = $this->makeBrand();
        $this->admin = $this->makeUser('admin');
    }

    /** $n completed, mutually rated bookings, each with its own creator. */
    private function rated(int $n, bool $positive = true): void
    {
        $offer = $this->makeOffer($this->brand);
        for ($i = 0; $i < $n; $i++) {
            Collaboration::forceCreate([
                'offer_id' => $offer->id, 'brand_profile_id' => $this->brand->id, 'influencer_profile_id' => $this->makeInfluencer()->id,
                'status' => 'completed', 'initiated_by' => 'creator', 'confirmed_at' => now()->subWeek(), 'completed_at' => now()->subDay(),
                'brand_rates_creator' => true, 'brand_rated_at' => now()->subDay(), 'creator_rates_brand' => $positive, 'creator_rated_at' => now()->subDay(),
            ]);
        }
    }

    public function test_a_brand_climbs_as_creators_rate_it_and_members_see_only_the_name(): void
    {
        $url = '/api/v1/profiles/'.$this->brand->user->username;
        $creator = $this->makeInfluencer()->user;
        $this->actingAs($creator)->getJson($url)->assertJsonPath('standing.label', 'Member')->assertJsonPath('standing.badge', null);

        $this->rated(5);
        $this->actingAs($creator)->getJson($url)->assertJsonPath('standing.label', 'Patron')->assertJsonPath('standing.badge.tier', 'patron')
            ->assertJsonPath('standing.badge.top', false)->assertJsonMissingPath('standing.earned')->assertJsonMissingPath('standing.set_by_admin');

        $this->rated(2, false); // 71% well rated
        $this->assertSame('member', Reputation::forBrand($this->brand)['status']);
    }

    /** User decision 2026-12-23: no brand shows a status, and the levels stay for later. */
    public function test_with_brand_statuses_off_nobody_sees_one(): void
    {
        config(['app.brand_statuses' => false]);
        $this->rated(5);
        $creator = $this->makeInfluencer()->user;
        $offer = $this->makeOffer($this->brand);

        $this->actingAs($creator)->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertOk()
            ->assertJsonPath('standing.status', null)->assertJsonPath('standing.label', null)->assertJsonPath('standing.badge', null)
            ->assertJsonPath('standing.completed', 5);
        $this->actingAs($creator)->getJson('/api/v1/invitations/'.$offer->code)->assertOk()->assertJsonPath('data.brand.badge', null);
        // Creators keep theirs.
        $this->actingAs($creator)->getJson('/api/v1/profiles/'.$creator->username)->assertJsonPath('standing.label', 'Member');

        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->assertDontSee(route('admin.brand-levels.index'));
        $this->actingAs($this->admin)->get(route('admin.brand-levels.index'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertDontSee('Save status');
        $this->actingAs($this->admin)->post(route('admin.users.status.update', $this->brand->user), ['status' => 'patron'])->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.users.edit', $creator))->assertOk()->assertSee('Save status');
    }

    public function test_an_admin_renames_a_level_and_changes_what_it_asks_for(): void
    {
        $this->rated(2);
        $this->assertSame('member', Reputation::forBrand($this->brand)['status']);

        $levels = BrandLevel::ladder()->mapWithKeys(fn (BrandLevel $l) => [$l->id => ['name' => $l->name] + $l->only(['min_rated', 'min_score', 'min_partners', 'no_cancel_months', 'active_months'])])->all();
        $patron = BrandLevel::query()->where('key', 'patron')->value('id');
        $first = BrandLevel::query()->where('key', 'member')->value('id');
        $levels[$patron] = ['name' => 'Friend', 'min_rated' => 2, 'min_partners' => 2] + $levels[$patron];
        $levels[$first]['min_rated'] = 50; // ignored: every brand starts there
        // Opened from Members.
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->assertSee(route('admin.brand-levels.index'));
        $this->actingAs($this->admin)->get(route('admin.brand-levels.index'))->assertOk()->assertSee('Signature');
        $this->actingAs($this->admin)->post(route('admin.brand-levels.update'), ['levels' => $levels])->assertSessionHas('admin_success');

        $this->assertSame(['patron', 'Friend'], [Reputation::forBrand($this->brand)['status'], Reputation::words(Reputation::forBrand($this->brand))]);
        $this->assertSame(0, BrandLevel::query()->find($first)->min_rated);

        // A manager may not; it is a setting of the club.
        $levels[$patron]['name'] = '';
        $this->actingAs($this->admin)->post(route('admin.brand-levels.update'), ['levels' => $levels])->assertSessionHasErrors();
        $manager = $this->makeUser('admin', ['admin_role' => 'manager']);
        $this->actingAs($manager)->post(route('admin.brand-levels.store'), ['name' => 'X', 'min_rated' => 1, 'min_score' => 1, 'min_partners' => 1])->assertForbidden();
    }

    public function test_levels_can_be_added_and_removed_and_a_fixed_one_falls_back(): void
    {
        $this->actingAs($this->admin)->post(route('admin.brand-levels.store'), ['name' => 'Grand House', 'min_rated' => 50, 'min_score' => 97, 'min_partners' => 20])->assertSessionHas('admin_success');
        $this->actingAs($this->admin)->post(route('admin.users.status.update', $this->brand->user), ['status' => 'grand_house'])->assertSessionHas('admin_success');
        $standing = Reputation::forBrand($this->brand->refresh());
        $this->assertSame(['grand_house', 'member', true, true], [$standing['status'], $standing['earned'], $standing['set_by_admin'], $standing['badge']['top']]);
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('Set by admin')->assertSee('Grand House');

        $this->actingAs($this->admin)->delete(route('admin.brand-levels.destroy', BrandLevel::query()->where('key', 'grand_house')->first()))->assertSessionHas('admin_success');
        $this->assertSame(['member', null], [Reputation::forBrand($this->brand->refresh())['status'], $this->brand->status_override]);
        $this->actingAs($this->admin)->delete(route('admin.brand-levels.destroy', BrandLevel::query()->where('key', 'member')->first()))->assertSessionHas('admin_error');
        $this->assertSame(4, BrandLevel::query()->count());
    }

    public function test_the_top_level_asks_for_no_cancelled_booking(): void
    {
        BrandLevel::query()->whereIn('key', ['patron', 'signature', 'city_elite'])->get()->each->update(['min_rated' => 1, 'min_partners' => 1]);
        $this->rated(1);
        $this->assertSame('city_elite', Reputation::forBrand($this->brand)['status']);

        $offer = $this->makeOffer($this->brand);
        Collaboration::forceCreate(['offer_id' => $offer->id, 'brand_profile_id' => $this->brand->id, 'influencer_profile_id' => $this->makeInfluencer()->id,
            'status' => 'cancelled', 'initiated_by' => 'creator', 'confirmed_at' => now()->subWeek(), 'cancelled_at' => now(), 'cancelled_by' => 'brand']);
        $this->assertSame('signature', Reputation::forBrand($this->brand)['status']);
    }

    public function test_the_inbox_badge_adds_updates_to_messages_and_updates_hold_no_messages(): void
    {
        $user = $this->brand->user;
        AppNotification::send($user, 'message', 'Mia wrote', 'Hello', '/inbox/CABCD');
        AppNotification::send($user, 'v2_reminder', 'Tomorrow: Brunch', null, '/requests/CABCD');

        $this->actingAs($user)->getJson('/api/v1/inbox/summary')->assertExactJson(['unread' => 1, 'messages' => 0, 'updates' => 1, 'elsewhere' => 0]);
        $this->actingAs($user)->getJson('/api/v1/notifications')->assertJsonCount(1, 'data')->assertJsonPath('unread', 1)->assertJsonPath('data.0.type', 'v2_reminder');
        $this->actingAs($user)->postJson('/api/v1/notifications/read')->assertOk();
        $this->actingAs($user)->getJson('/api/v1/inbox/summary')->assertJsonPath('unread', 0);
    }
}
