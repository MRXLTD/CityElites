<?php

namespace Tests\Feature;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Admin over members: suspension that bites at once, safe deletion, approval, profile edits. */
class AdminMembersTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $admin;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private CollaborationMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('admin');
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
        $this->offer = $this->makeOffer($this->brand);
        $this->machine = app(CollaborationMachine::class);
    }

    private function slot(array $attributes = []): OfferSlot
    {
        return OfferSlot::query()->create(array_merge(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 1, 'party_size_max' => 2], $attributes));
    }

    private function confirmed(OfferSlot $slot, ?InfluencerProfile $creator = null): Collaboration
    {
        return $this->machine->accept($this->machine->request($creator ?? $this->creator, $this->offer, $slot), $this->brand->user);
    }

    // ---- suspension ---------------------------------------------------

    public function test_suspending_takes_effect_at_once_and_signs_only_an_admin_out(): void
    {
        config(['session.driver' => 'database']);
        $member = $this->creator->user;
        $colleague = $this->makeUser('admin', ['admin_role' => 'support']);
        foreach ([$member, $colleague] as $user) {
            $user->createToken('phone');
            DB::table('sessions')->insert(['id' => "s{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
            $this->actingAs($this->admin)->post(route('admin.users.suspend', $user))->assertRedirect()->assertSessionHas('admin_success');
        }
        // The member's app stays logged in and shows the page that says so (SuspendedAndBackTest); an admin is out.
        $this->assertSame([1, 1], [$member->tokens()->count(), DB::table('sessions')->where('user_id', $member->id)->count()]);
        $this->assertSame([0, 0], [$colleague->tokens()->count(), DB::table('sessions')->where('user_id', $colleague->id)->count()]);

        config(['session.driver' => 'array']);
        $this->actingAs($member->fresh(), 'sanctum')->getJson('/api/v1/inbox')->assertForbidden()->assertJsonPath('error.code', 'account_suspended');
    }

    public function test_a_suspended_member_can_neither_request_nor_be_requested_nor_invited(): void
    {
        $slot = $this->slot();
        $this->brand->user->forceFill(['suspended_at' => now()])->save();
        try {
            $this->machine->request($this->creator, $this->offer, $slot);
            $this->fail('A suspended brand cannot be requested.');
        } catch (\App\Domain\Collaboration\CollaborationException $e) {
            $this->assertSame('invitation_inactive', $e->context['why']);
        }

        $this->brand->user->forceFill(['suspended_at' => null])->save();
        $this->creator->user->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($this->brand->user, 'sanctum')->postJson("/api/v1/house/invitations/{$this->offer->code}/invite", ['username' => $this->creator->user->username, 'slot_id' => $slot->id])->assertNotFound();
    }

    // ---- deletion -----------------------------------------------------

    public function test_a_member_deleting_their_account_cancels_open_bookings_tells_the_brand_and_moves_the_waitlist(): void
    {
        Storage::fake('local');
        $slot = $this->slot();
        $mine = $this->confirmed($slot);
        Storage::disk('local')->put("chat/{$mine->id}/a.jpg", 'x');
        $waiting = $this->machine->request($this->makeInfluencer(), $this->offer, $slot);
        $this->assertSame(Status::Waitlisted, $waiting->status);

        $this->creator->user->forceFill(['password' => 'correct horse'])->save();
        $this->actingAs($this->creator->user->fresh(), 'sanctum')->postJson('/api/v1/account/delete', ['password' => 'correct horse'])->assertOk();

        $this->assertNull(User::query()->find($this->creator->user_id));
        $this->assertNull(Collaboration::query()->find($mine->id));
        $this->assertSame(Status::Requested, $waiting->refresh()->status);
        Storage::disk('local')->assertMissing("chat/{$mine->id}/a.jpg");

        $told = AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'v2_cancelled')->sole();
        $this->assertNull($told->url, 'The booking is gone, so its link is too.');
        // The brand also hears about the request it now has to answer.
        $this->assertSame(1, AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'v2_promoted')->count());
    }

    public function test_admin_deleting_an_invitation_tells_both_parties_first(): void
    {
        $c = $this->confirmed($this->slot());

        $this->actingAs($this->admin)->delete(route('admin.invitations.destroy', $this->offer))->assertRedirect(route('admin.invitations.index'));

        $this->assertNull(Offer::query()->find($this->offer->id));
        foreach ([$this->brand->user_id, $this->creator->user_id] as $userId) {
            $this->assertSame(1, AppNotification::query()->where('user_id', $userId)->where('type', 'v2_cancelled')->count());
        }
        $this->assertSame(0, AppNotification::query()->where('url', 'like', "%{$c->code}")->count());
    }

    public function test_admin_deleting_a_brand_tells_its_creators(): void
    {
        $this->confirmed($this->slot());
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('1 open');
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->brand->user))->assertRedirect(route('admin.users.index'));
        $this->assertSame(1, AppNotification::query()->where('user_id', $this->creator->user_id)->where('type', 'v2_cancelled')->count());
    }

    // ---- approval and lists -------------------------------------------

    public function test_admin_approves_a_member_who_then_appears_in_the_club(): void
    {
        $user = $this->creator->user;
        $user->forceFill(['account_status' => 1])->save();
        $this->actingAs($this->admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('Not approved: can sign in, but not use the app.');
        $club = fn () => collect($this->actingAs($this->brand->user, 'sanctum')->getJson('/api/v1/house/club')->assertOk()->json('data'))->pluck('code');
        $this->assertNotContains($user->code, $club());

        $this->actingAs($this->admin, 'web')->post(route('admin.users.status', $user), ['account_status' => 2])->assertSessionHasNoErrors();
        $this->assertSame(2, (int) $user->refresh()->account_status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertContains($user->code, $club());

        $this->actingAs($this->admin, 'web')->post(route('admin.users.status', $user), ['account_status' => 9])->assertSessionHasErrors('account_status');
        $this->actingAs($this->admin, 'web')->post(route('admin.users.status', $this->admin), ['account_status' => 2])->assertNotFound();
    }

    public function test_the_member_list_filters_by_state_and_finds_by_code_and_brand_name(): void
    {
        $approved = $this->makeInfluencer()->user;
        $approved->forceFill(['account_status' => 2])->save();
        $open = $this->creator->user;
        $open->forceFill(['account_status' => 1])->save();

        $this->actingAs($this->admin)->get('/admin/users?state=unapproved')->assertOk()->assertSee($open->email)->assertDontSee($approved->email);
        $this->actingAs($this->admin)->get('/admin/users?q='.$open->code)->assertOk()->assertSee($open->email)->assertDontSee($approved->email);
        // Brands are listed by their business name, not their contact person.
        $this->actingAs($this->admin)->get('/admin/users?q='.urlencode($this->brand->business_name))->assertOk()->assertSee($this->brand->business_name);
    }

    // ---- profile edits --------------------------------------------------

    public function test_saving_handles_keeps_the_count_of_the_ones_that_did_not_change(): void
    {
        $ig = $this->creator->socials()->first();
        $this->actingAs($this->admin)->post(route('admin.users.socials.update', $this->creator->user), ['socials' => [
            ['platform' => 'instagram', 'username' => $ig->username],
            ['platform' => 'tiktok', 'username' => '@newhandle'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(50000, (int) $this->creator->socials()->where('platform', 'instagram')->value('following_count'));
        $this->assertSame('newhandle', $this->creator->socials()->where('platform', 'tiktok')->value('username'));

        // The member's own Account screen behaves the same.
        $this->actingAs($this->creator->user, 'sanctum')->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'instagram', 'username' => $ig->username]]])->assertOk();
        $this->assertSame(50000, (int) $this->creator->socials()->sole()->following_count);

        // One handle per platform, and none is allowed too.
        $this->actingAs($this->admin, 'web')->post(route('admin.users.socials.update', $this->creator->user), ['socials' => [
            ['platform' => 'x', 'username' => 'a'], ['platform' => 'x', 'username' => 'b'],
        ]])->assertSessionHasErrors('socials.0.platform');
        $this->actingAs($this->admin, 'web')->post(route('admin.users.socials.update', $this->creator->user), [])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->creator->socials()->count());
        $this->actingAs($this->admin, 'web')->post(route('admin.users.content.update', $this->creator->user), [])->assertSessionHasNoErrors();
    }

    public function test_an_admin_photo_and_location_complete_a_brand_like_the_app_does(): void
    {
        Storage::fake('public');
        $this->brand->forceFill(['profile_completed_at' => null])->save();
        $this->actingAs($this->admin)->post(route('admin.users.avatar', $this->brand->user), ['avatar' => UploadedFile::fake()->image('a.jpg', 600, 600)])->assertSessionHasNoErrors();
        $this->assertNotNull($this->brand->refresh()->profile_completed_at);
    }

    public function test_a_photo_can_be_framed_before_an_admin_uploads_it(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->creator->user))->assertOk()
            ->assertSee('data-frame="1200x1200" data-square', false)->assertSee('gfx/scripts/admin-photo-framer.js');

        // Sent without it (no script): cropped from the centre, still a square.
        Storage::fake('public');
        $this->actingAs($this->admin)->post(route('admin.users.avatar', $this->creator->user), ['avatar' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertSessionHasNoErrors();
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get(Str::after($this->creator->refresh()->profile_image, 'storage/')));
        $this->assertSame([500, 500], [$width, $height]);
    }

    public function test_admin_saves_phones_in_the_apps_format_and_emails_in_lower_case(): void
    {
        $base = ['username' => $this->brand->user->username, 'email' => 'Hello@Brand.Test', 'business_name' => 'Club', 'contact_name' => 'Ana'];
        $this->actingAs($this->admin)->patch(route('admin.users.update', $this->brand->user), $base + ['contact_phone' => '020 7946'])->assertSessionHasErrors('contact_phone');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $this->brand->user), $base + ['contact_phone' => '+44 20 7946 0000'])->assertSessionHasNoErrors();
        $this->assertSame('+442079460000', $this->brand->refresh()->contact_phone);
        $this->assertSame('hello@brand.test', $this->brand->user->refresh()->email);
    }

    public function test_a_new_password_ends_old_sign_ins(): void
    {
        $user = $this->brand->user;
        $user->createToken('phone');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['username' => $user->username, 'email' => $user->email, 'business_name' => 'Club', 'password' => 'a new password'])->assertSessionHasNoErrors();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_ignores_capitals_in_the_email_address(): void
    {
        $this->creator->user->forceFill(['email' => 'Mixed.Case@example.test', 'password' => 'correct horse'])->save();
        foreach (['mixed.case@example.test', 'Mixed.Case@example.test', 'MIXED.CASE@EXAMPLE.TEST'] as $email) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'correct horse', 'device_name' => 'phone'])->assertOk()->assertJsonPath('user.id', $this->creator->user_id);
        }
    }

    public function test_invitation_states_in_admin_match_what_creators_can_ask_for(): void
    {
        $this->slot();
        $undated = $this->makeOffer($this->brand);
        $ended = $this->makeOffer($this->brand);
        $this->slot(['offer_id' => $ended->id, 'starts_at' => now()->subHour()]);
        $paused = $this->makeOffer($this->brand, ['status' => 'inactive']);
        $this->slot(['offer_id' => $paused->id]);

        foreach (['live' => $this->offer, 'undated' => $undated, 'ended' => $ended, 'paused' => $paused] as $state => $offer) {
            $this->assertSame($state, \App\Http\Controllers\Admin\OfferController::stateOf($offer->fresh()));
            $page = $this->actingAs($this->admin)->get("/admin/invitations?state={$state}")->assertOk()->assertSee($offer->code);
            foreach ([$this->offer, $undated, $ended, $paused] as $other) {
                $other->is($offer) || $page->assertDontSee($other->code);
            }
        }
        $this->assertSame(['live' => 1, 'paused' => 1, 'ended' => 1, 'undated' => 1], \App\Http\Controllers\Admin\OfferController::counts());
    }

    public function test_every_admin_page_renders(): void
    {
        $this->confirmed($this->slot());
        $this->makeOffer($this->brand);
        foreach (['/admin', '/admin/users', '/admin/users?type=admin', '/admin/membership', '/admin/inbox', '/admin/inbox?from=website&filter=all', '/admin/announcements', '/admin/health', '/admin/texts', '/admin/collaborations?when=today', '/admin/collaborations?status=open', "/admin/invitations/{$this->offer->code}",
            '/admin/invitations', '/admin/invitations?state=live', '/admin/invitations?state=paused', '/admin/invitations?state=ended', '/admin/invitations?state=undated', '/admin/invitations?reward=experience&type=review&q=x',
            "/admin/users/{$this->admin->code}/edit", "/admin/users/{$this->brand->user->code}/edit", "/admin/users/{$this->creator->user->code}/edit"] as $path) {
            $this->actingAs($this->admin)->get($path)->assertOk();
        }
    }

    public function test_an_unapproved_member_can_only_see_that_they_wait_and_leave(): void
    {
        $user = $this->creator->user;
        $user->forceFill(['account_status' => 1, 'password' => 'correct horse'])->save();
        $api = fn () => $this->actingAs($user->fresh(), 'sanctum');
        $api()->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.approved', false);
        foreach (['/api/v1/invitations', '/api/v1/collaborations', '/api/v1/inbox'] as $path) {
            $api()->getJson($path)->assertForbidden()->assertJsonPath('error.code', 'membership_pending');
        }
        $api()->getJson('/api/v1/account')->assertOk();
        $api()->postJson('/api/v1/account/delete', ['password' => 'correct horse'])->assertOk();
    }

    public function test_suspending_can_cancel_open_bookings_too(): void
    {
        $kept = $this->confirmed($this->slot());
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->creator->user))->assertSee('Also cancel the open booking');
        $this->actingAs($this->admin)->post(route('admin.users.suspend', $this->creator->user))->assertSessionHas('admin_success');
        $this->assertSame(Status::Confirmed, $kept->refresh()->status);

        $this->actingAs($this->admin)->post(route('admin.users.suspend', $this->creator->user));
        $this->actingAs($this->admin)->post(route('admin.users.suspend', $this->creator->user), ['cancel_bookings' => '1'])->assertSessionHas('admin_success');
        $this->assertSame(Status::Cancelled, $kept->refresh()->status);
        $this->assertSame(1, AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'v2_cancelled')->count());
    }

    public function test_creators_choose_their_niches(): void
    {
        $ids = collect(range(1, 9))->map(fn ($i) => \App\Models\ContentNiche::query()->create(['name' => "Niche $i", 'slug' => "n$i", 'sort_order' => $i])->id);
        $api = fn () => $this->actingAs($this->creator->user, 'sanctum');
        $api()->putJson('/api/v1/account/niches', ['ids' => $ids->take(3)->all()])->assertOk()->assertJsonPath('niche_ids', $ids->take(3)->all())->assertJsonPath('max_niches', 4);
        $api()->putJson('/api/v1/account/niches', ['ids' => $ids->take(5)->all()])->assertStatus(422); // at most four
        $api()->putJson('/api/v1/account/niches', ['ids' => $ids->all()])->assertStatus(422);
        $api()->putJson('/api/v1/account/niches', ['ids' => []])->assertStatus(422);
    }

    public function test_a_brand_says_what_it_is_about(): void
    {
        [$food, $music] = [\App\Models\ContentNiche::query()->create(['name' => 'Food', 'slug' => 'food', 'sort_order' => 1]), \App\Models\ContentNiche::query()->create(['name' => 'Music', 'slug' => 'music', 'sort_order' => 2])];
        $api = fn () => $this->actingAs($this->brand->user, 'sanctum');
        $api()->getJson('/api/v1/account')->assertJsonPath('niche_ids', [])->assertJsonPath('niches.1.name', 'Music');
        $api()->putJson('/api/v1/account/niches', ['ids' => [$music->id, $food->id]])->assertOk()->assertJsonPath('niche_ids', [$music->id, $food->id]);
        $api()->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertJsonPath('niches', ['Music', 'Food']);
        // None again: its open invitations say it.
        $api()->putJson('/api/v1/account/niches', ['ids' => []])->assertOk();
        $api()->getJson('/api/v1/profiles/'.$this->brand->user->username)->assertJsonPath('niches', []);
        $this->actingAs($this->admin)->post(route('admin.users.content.update', $this->brand->user), ['niches' => [$food->id]])->assertSessionHas('admin_success', 'Niches updated.');
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('Food');
    }

    public function test_an_admin_changes_a_card_number(): void
    {
        $member = $this->creator->user;
        $old = $member->cardNumber();
        $post = fn (array $data) => $this->actingAs($this->admin)->from('/admin')->post(route('admin.users.card-number.update', $member), $data);
        $valid = fn (string $seven) => $seven.User::luhnDigit($seven);

        $post(['card_number' => '2121 345'.User::luhnDigit('2121345')])->assertSessionHasErrors(['card_number' => 'A card number never begins with 0 or 2.']);
        $post(['card_number' => '12345678'])->assertSessionHasErrors('card_number');
        $post(['card_number' => '7272336'.((int) User::luhnDigit('7272336') + 1) % 10])->assertSessionHasErrors(['card_number' => 'The last digit is a check digit: here it has to be '.User::luhnDigit('7272336').'.']);
        $other = $this->makeInfluencer()->user;
        $other->forceFill(['card_number' => $valid('8888123')])->save();
        $post(['card_number' => $valid('8888123')])->assertSessionHasErrors('card_number');
        $this->assertSame($old, $member->fresh()->card_number);

        $post(['card_number' => '7272 336'.User::luhnDigit('7272336')])->assertSessionHas('admin_success');
        $this->assertSame($valid('7272336'), $member->fresh()->card_number);
        $post(['next' => '1'])->assertSessionHas('admin_success');
        $this->assertNotSame($valid('7272336'), $member->fresh()->card_number);
        $this->assertTrue(User::isCardNumber($member->fresh()->card_number));
        // Nobody is told.
        $this->assertSame(0, \App\Models\AppNotification::query()->count());
    }
}
