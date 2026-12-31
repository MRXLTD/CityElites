<?php

namespace Tests\Feature;

use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The search of the admin's top bar, and how the admin looks. */
class AdminSearchTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_it_finds_members_and_invitations_by_name_and_code(): void
    {
        $brand = $this->makeBrand();
        $brand->forceFill(['business_name' => 'Harbour Kitchen'])->save();
        $offer = $this->makeOffer($brand, ['name' => 'Sunday harbour lunch']);
        $creator = $this->makeInfluencer()->user;
        $this->actingAs($this->makeUser('admin', ['admin_role' => 'support']));

        $this->assertSame(['Harbour Kitchen', 'Sunday harbour lunch'], collect($this->getJson(route('admin.search', ['q' => 'harbour']))->assertOk()->json())->pluck('title')->all());
        $this->assertSame([route('admin.users.edit', $creator)], collect($this->getJson(route('admin.search', ['q' => strtolower($creator->code)]))->json())->pluck('url')->all());
        $this->assertSame([route('admin.invitations.edit', $offer)], collect($this->getJson(route('admin.search', ['q' => $offer->code]))->json())->pluck('url')->all());
        $this->assertSame([], $this->getJson(route('admin.search', ['q' => 'h']))->json());
        $this->assertSame([], $this->getJson(route('admin.search', ['q' => '100%_']))->json());
        $this->assertInstanceOf(Offer::class, $offer);
    }

    public function test_members_cannot_search_there(): void
    {
        $this->actingAs($this->makeInfluencer()->user)->get(route('admin.search', ['q' => 'harbour']))->assertRedirect('/admin');
    }

    public function test_an_admin_chooses_dark_light_or_the_computers_own(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(route('admin.security.appearance'), ['mode' => 'light'])->assertRedirect();
        $this->assertSame('light', $admin->refresh()->theme_mode);
        $this->get('/admin')->assertSee('data-theme="light"', false);
        $this->post(route('admin.security.appearance'), ['mode' => 'pink'])->assertSessionHasErrors('mode');
    }
}
