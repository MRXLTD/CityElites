<?php

namespace Tests\Feature;

use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\ThreadService;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The admin's side of a brand's team and of brands without a login of their own. */
class AdminTeamTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $admin;

    private BrandProfile $brand;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = $this->makeUser('admin');
        $this->brand = $this->makeBrand();
        $this->brand->forceFill(['business_name' => 'Harbour Kitchen'])->save();
        $this->ana = $this->makeUser('team', ['name' => 'Ana Reis', 'username' => null, 'setup_completed_at' => null]);
        TeamMember::query()->create(['brand_profile_id' => $this->brand->id, 'user_id' => $this->ana->id]);
    }

    public function test_the_members_list_and_pages_show_who_works_for_whom(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index', ['type' => 'team']))->assertOk()
            ->assertSee('Ana Reis')->assertSee('Harbour Kitchen')->assertSee('Team member')->assertDontSee('Still setting up</span>', false)->assertDontSee($this->brand->user->email);
        // A brand's name finds its people too.
        $this->get(route('admin.users.index', ['q' => 'harbour']))->assertSee('Ana Reis')->assertSee($this->brand->user->email);
        $this->get(route('admin.users.edit', $this->ana))->assertOk()->assertSee('Works for')->assertSee('Harbour Kitchen')->assertDontSee('Username</label>', false);
        $this->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('Team (2)')->assertSee('Ana Reis')->assertSee('Owner')->assertSee('All locations');

        // Their name and email can be changed, without a username.
        $this->patch(route('admin.users.update', $this->ana), ['name' => 'Ana Maria Reis', 'email' => 'Ana.Reis@example.test'])->assertSessionHas('admin_success');
        $this->assertSame(['Ana Maria Reis', 'ana.reis@example.test', null], [$this->ana->fresh()->name, $this->ana->fresh()->email, $this->ana->fresh()->username]);
    }

    public function test_an_admin_takes_somebody_out_and_withdraws_an_invitation(): void
    {
        app(Team::class)->invite($this->brand, $this->brand->user, 'rui@example.test', null);
        $invite = TeamInvite::query()->sole();
        $seat = TeamMember::query()->where('user_id', $this->ana->id)->sole();
        $main = TeamMember::query()->where('user_id', $this->brand->user_id)->sole();
        $other = $this->makeBrand();

        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertSee('rui@example.test')->assertSee('Not joined yet');
        $this->delete(route('admin.users.team-invites.destroy', [$other->user, $invite]))->assertNotFound();
        $this->delete(route('admin.users.team-invites.destroy', [$this->brand->user, $invite]))->assertSessionHas('admin_success');
        $this->assertSame(0, TeamInvite::query()->count());

        $this->delete(route('admin.users.team.destroy', [$other->user, $seat]))->assertNotFound();
        $this->delete(route('admin.users.team.destroy', [$this->brand->user, $main]))->assertSessionHas('admin_error', 'The owner of a brand stays in its team.');
        $this->delete(route('admin.users.team.destroy', [$this->brand->user, $seat]))->assertSessionHas('admin_success', 'Ana Reis is no longer in the team.');
        $this->assertNull($this->ana->fresh());
    }

    public function test_an_admin_changes_what_somebody_may_do_and_who_owns_the_brand(): void
    {
        $seat = TeamMember::query()->where('user_id', $this->ana->id)->sole();
        $main = TeamMember::query()->where('user_id', $this->brand->user_id)->sole();
        $other = $this->makeBrand();
        $this->actingAs($this->admin);

        $this->patch(route('admin.users.team.role', [$other->user, $seat]), ['role' => 'staff'])->assertNotFound();
        $this->patch(route('admin.users.team.role', [$this->brand->user, $seat]), ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->patch(route('admin.users.team.role', [$this->brand->user, $seat]), ['role' => TeamMember::STAFF])->assertSessionHas('admin_success', 'Ana Reis is staff now.');
        $this->assertSame(TeamMember::STAFF, $seat->fresh()->role);

        $this->post(route('admin.users.team.owner', [$other->user, $seat]))->assertNotFound();
        $this->post(route('admin.users.team.owner', [$this->brand->user, $main]))->assertNotFound();
        $this->post(route('admin.users.team.owner', [$this->brand->user, $seat]))->assertSessionHas('admin_success');
        $this->assertSame([true, 1], [(bool) TeamMember::query()->where('brand_profile_id', $this->brand->id)->where('user_id', $this->ana->id)->value('main'), TeamMember::query()->where('brand_profile_id', $this->brand->id)->where('main', true)->count()]);
    }

    public function test_a_brand_without_a_login_of_its_own_can_be_edited_and_deleted_before_whoever_opened_it(): void
    {
        config(['membership.several_brands' => true]);
        $second = app(Team::class)->open($this->ana, 'Rooftop 22');
        $this->actingAs($this->admin)->get(route('admin.users.edit', $second->user))->assertOk()->assertSee('No login of its own')->assertSee('Ana Reis')->assertDontSee('New Password');
        $this->get(route('admin.users.index', ['q' => 'rooftop']))->assertSee('With '.$this->ana->email);
        $this->patch(route('admin.users.update', $second->user), ['business_name' => 'Rooftop 23', 'username' => 'rooftop-23', 'contact_name' => 'Ana Reis'])->assertSessionHas('admin_success');
        $this->assertSame(['rooftop-23', null], [$second->user->fresh()->username, $second->user->fresh()->email]);

        // Who opened a brand can't go before it.
        $this->delete(route('admin.users.destroy', $this->ana))->assertSessionHas('admin_error', 'They opened Rooftop 23. Delete that brand first.');
        $this->assertNotNull($this->ana->fresh());
        $this->delete(route('admin.users.destroy', $second->user))->assertSessionHas('admin_success');
        $this->assertNotNull($this->ana->fresh(), 'still works for Harbour Kitchen');
        $this->assertDatabaseHas('cancelled_cards', ['name' => 'Rooftop 23', 'email' => $this->ana->email]);
        $this->delete(route('admin.users.destroy', $this->ana))->assertSessionHas('admin_success');
        $this->assertNull($this->ana->fresh());
        $this->assertNotNull($this->brand->fresh());
    }

    public function test_a_bookings_history_and_messages_name_the_person(): void
    {
        $offer = $this->makeOffer($this->brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 5]);
        $c = app(CollaborationMachine::class)->request($this->makeInfluencer(), $offer, $slot, null, 1, $this->brand->locations()->value('id'));
        $account = Acting::begin($this->ana)->account;
        app(CollaborationMachine::class)->accept($c, $account);
        app(ThreadService::class)->send($c->fresh(), $account, 'See you soon');

        $this->actingAs($this->admin)->get(route('admin.collaborations.show', $c))->assertOk()
            ->assertSeeInOrder(['Harbour Kitchen (Ana Reis)', 'Harbour Kitchen</strong> (Ana Reis)'], false);
    }
}
