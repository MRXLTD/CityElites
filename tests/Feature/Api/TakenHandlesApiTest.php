<?php

namespace Tests\Feature\Api;

use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\Setup;
use App\Domain\Social\TakenHandles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** A social media profile belongs to one member (user decision 2026-12-31). */
class TakenHandlesApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = $this->makeInfluencer()->user;
        $this->second = $this->makeInfluencer()->user;
        $this->second->forceFill(['setup_completed_at' => now(), 'setup_done' => Setup::steps($this->second)])->save();
        $this->first->influencerProfile->syncSocials([['platform' => 'instagram', 'username' => 'Mia.Travels']]);
        $this->second->influencerProfile->syncSocials([['platform' => 'instagram', 'username' => 'leo_eats']]);
    }

    private function check(array $socials)
    {
        return $this->actingAs($this->second)->postJson('/api/v1/account/socials/check', ['socials' => $socials])->assertOk();
    }

    public function test_one_an_approved_member_has_is_said_and_refused(): void
    {
        $theirs = [['platform' => 'instagram', 'username' => '@mia.TRAVELS']];
        $this->check($theirs)->assertJsonPath('problems.0.platform', 'instagram')
            ->assertJsonPath('problems.0.message', 'Another member already uses @mia.travels on Instagram. If it’s yours, please write to us.');
        $this->actingAs($this->second)->putJson('/api/v1/account/socials', ['socials' => $theirs])->assertStatus(422)->assertJsonValidationErrors('socials');
        $this->assertSame('leo_eats', $this->second->influencerProfile->socials()->value('username'));

        // The same name on another platform is another account, and one's own is one's own.
        $this->check([['platform' => 'tiktok', 'username' => 'mia.travels'], ['platform' => 'instagram', 'username' => 'leo_eats']])->assertExactJson(['problems' => []]);

        // Nobody has been approved with it yet.
        $this->first->forceFill(['account_status' => 1])->save();
        $this->check($theirs)->assertExactJson(['problems' => []]);
        $this->actingAs($this->second)->putJson('/api/v1/account/socials', ['socials' => $theirs])->assertOk();
    }

    public function test_a_brands_count_too(): void
    {
        $brand = $this->makeBrand();
        $brand->syncSocials([['platform' => 'x', 'username' => 'harbour']]);
        $this->check([['platform' => 'x', 'username' => 'Harbour']])->assertJsonCount(1, 'problems');
        $this->assertTrue($brand->user->is(TakenHandles::by('x', 'harbour')));
        $this->assertNull(TakenHandles::by('x', 'harbour', $brand->user));
    }

    public function test_who_had_the_same_before_keeps_it(): void
    {
        $this->second->influencerProfile->syncSocials([['platform' => 'instagram', 'username' => 'mia.travels']]);
        $this->actingAs($this->second)->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => 'mia.travels'], ['platform' => 'x', 'username' => 'leo']]])->assertOk();

        // But not in the first setup: there it has to be changed.
        $this->second->forceFill(['setup_completed_at' => null])->save();
        $this->check([['platform' => 'instagram', 'username' => 'mia.travels']])->assertJsonCount(1, 'problems');
    }

    /** Our team is warned while it reviews a request, whoever has the profile (user decision 2026-12-31). */
    public function test_a_request_warns_the_admin(): void
    {
        $request = MembershipRequest::query()->forceCreate(['type' => 'creator', 'status' => 'pending', 'name' => 'Nora Lind', 'email' => 'nora@example.com', 'details' => ['socials' => [
            ['platform' => 'instagram', 'username' => '@Mia.Travels'], ['platform' => 'x', 'username' => 'noralind'],
        ]]]);
        $page = fn () => $this->actingAs(User::factory()->create(['account_type' => 'admin', 'account_status' => 2]))->get(route('admin.membership.show', $request))->assertOk();
        $page()->assertSee('Another account already has one of these')->assertSee('Instagram @Mia.Travels')->assertSee($this->first->displayName())->assertSee('asked for another one in the first setup');

        // Somebody who waits for approval has it: nothing stops the new one, but our team knows.
        $this->first->forceFill(['account_status' => 1])->save();
        $page()->assertSee('Another account already has one of these')->assertSee('not approved')->assertDontSee('asked for another one in the first setup');

        $this->first->influencerProfile->syncSocials([['platform' => 'instagram', 'username' => 'mia']]);
        $page()->assertDontSee('already has one of these')->assertDontSee('>Taken<', false);
    }
}
