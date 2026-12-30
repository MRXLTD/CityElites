<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\SupportDesk\SupportTicket;
use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Mail\NoticeMail;
use App\Mail\TeamInviteMail;
use App\Mail\UnreadMessagesMail;
use App\Models\AppNotification;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\CancelledCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Settings → Manage team, and one login for several brands (user decisions 2026-12-25). */
class TeamApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        $this->brand = $this->makeBrand();
        $this->brand->forceFill(['business_name' => 'Harbour Kitchen', 'contact_name' => 'Sofia Almeida'])->save();
        $this->brand->user->forceFill(['name' => 'Sofia Almeida'])->save();
    }

    /** Every request finds out anew who is signed in, as on the site: a brand's person never stays the brand. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** Signed in on a phone; `$brand` is the one the app shows. */
    private function as(User $login, ?BrandProfile $brand = null): static
    {
        $this->flushHeaders();

        return $this->withToken($login->createToken('iPhone')->plainTextToken)->withHeaders($brand ? ['X-Brand' => $brand->user->code] : []);
    }

    /** Asks an address into the team and returns the link's token. */
    private function invited(string $email, ?array $locations = null, ?BrandProfile $brand = null): ?string
    {
        $brand ??= $this->brand;
        $this->as(Team::main($brand), $brand)->postJson('/api/v1/house/team/invites', ['email' => $email, 'location_ids' => $locations])->assertOk();
        $token = null;
        Mail::assertSent(TeamInviteMail::class, function (TeamInviteMail $m) use ($email, &$token) {
            if ($m->hasTo(strtolower($email))) {
                $token = $m->token;
            }

            return true;
        });

        return $token;
    }

    /** Somebody new in the team, with a login of their own. */
    private function member(string $name, ?array $locations = null, ?BrandProfile $brand = null): User
    {
        $email = strtolower(str_replace(' ', '.', $name)).'@example.test';
        $token = $this->invited($email, $locations, $brand);
        $this->flushHeaders();
        $this->postJson('/api/v1/team/accept', ['token' => $token, 'name' => $name, 'device_name' => 'iPhone'])->assertOk();

        return User::findByEmail($email);
    }

    private function place(string $street, ?BrandProfile $brand = null): BrandLocation
    {
        return BrandLocation::forceCreate(['brand_profile_id' => ($brand ?? $this->brand)->id, 'formatted_address' => "$street, Riga", 'latitude' => 56.95, 'longitude' => 24.1]);
    }

    private function booking(?BrandLocation $at = null, ?BrandProfile $brand = null): Collaboration
    {
        $offer = $this->makeOffer($brand ?? $this->brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(3)->setTime(19, 0), 'capacity' => 5]);

        return app(CollaborationMachine::class)->request($this->makeInfluencer(), $offer, $slot, null, 1, $at?->id ?? $offer->brandProfile->locations()->orderBy('id')->value('id'));
    }

    public function test_somebody_is_invited_by_email_and_joins_with_a_login_of_their_own(): void
    {
        $token = $this->invited('Ana@Example.test');
        $this->assertNotNull($token);
        $this->getJson('/api/v1/house/team')->assertOk()
            ->assertJsonPath('members.0.name', 'Sofia Almeida')->assertJsonPath('members.0.main', true)->assertJsonPath('members.0.you', true)
            ->assertJsonPath('invites.0.email', 'ana@example.test')->assertJsonPath('invites.0.all_locations', true)->assertJsonPath('invites.0.expired', false);

        $this->flushHeaders();
        $this->getJson("/api/v1/team/invitation/$token")->assertOk()
            ->assertExactJson(['brand' => 'Harbour Kitchen', 'image_url' => null, 'by' => 'Sofia Almeida', 'email' => 'ana@example.test', 'known' => false]);
        $this->postJson('/api/v1/team/accept', ['token' => $token])->assertStatus(422)->assertJsonValidationErrors('name');

        $answer = $this->postJson('/api/v1/team/accept', ['token' => $token, 'name' => 'Ana Reis', 'device_name' => 'iPhone'])->assertOk()
            ->assertJsonPath('user.display_name', 'Harbour Kitchen')->assertJsonPath('user.name', 'Ana Reis')->assertJsonPath('user.email', 'ana@example.test')
            ->assertJsonPath('user.account_type', 'brand')->assertJsonPath('user.main', false)->assertJsonPath('user.approved', true)
            ->assertJsonPath('user.brands.0.code', $this->brand->user->code)->assertJsonPath('user.brands.0.current', true);
        $this->assertNotNull($answer->json('token'));

        $ana = User::findByEmail('ana@example.test');
        $this->assertSame('team', $ana->account_type);
        $this->assertStringStartsWith('P', $ana->code);
        $this->assertNull($ana->username);
        $this->assertNotNull($ana->terms_accepted_at);

        // The link works once.
        $this->getJson("/api/v1/team/invitation/$token")->assertNotFound()->assertJsonPath('error.code', 'invalid_invite');
        $this->postJson('/api/v1/team/accept', ['token' => $token, 'name' => 'Ana Reis'])->assertNotFound();
        $this->as($this->brand->user)->getJson('/api/v1/house/team')->assertJsonCount(2, 'members')->assertJsonCount(0, 'invites')->assertJsonPath('members.1.name', 'Ana Reis')->assertJsonPath('members.1.you', false);
        // Inviting them again is refused, in capitals too.
        $this->postJson('/api/v1/house/team/invites', ['email' => 'ANA@example.test'])->assertStatus(409)->assertJsonPath('error.code', 'already_in_team');
    }

    public function test_on_the_website_the_session_stays_the_persons(): void
    {
        $token = $this->invited('ana@example.test');
        $this->flushHeaders();
        $this->withHeaders(['Referer' => config('app.url'), 'X-Brand' => $this->brand->user->code]);
        $this->postJson('/api/v1/team/accept', ['token' => $token, 'name' => 'Ana Reis'])->assertOk()->assertJsonPath('token', null);
        foreach ([1, 2] as $again) {
            $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('name', 'Ana Reis')->assertJsonPath('display_name', 'Harbour Kitchen');
            $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.name', 'Ana Reis');
            $this->getJson('/api/v1/collaborations')->assertOk();
        }
        $this->postJson('/api/v1/auth/logout')->assertSuccessful();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_an_invitation_ends_after_two_weeks_or_when_it_is_withdrawn_or_sent_again(): void
    {
        $first = $this->invited('ana@example.test');
        $id = TeamInvite::query()->value('id');
        $this->travel(1)->minutes();
        $this->as($this->brand->user)->postJson("/api/v1/house/team/invites/$id/resend")->assertOk()->assertJsonCount(1, 'invites');
        $this->getJson("/api/v1/team/invitation/$first")->assertNotFound();
        $second = null;
        Mail::assertSent(TeamInviteMail::class, function (TeamInviteMail $m) use (&$second) {
            $second = $m->token;

            return true;
        });
        $this->assertNotSame($first, $second);
        $this->getJson("/api/v1/team/invitation/$second")->assertOk();
        $this->travel(Team::INVITE_DAYS + 1)->days();
        $this->getJson("/api/v1/team/invitation/$second")->assertNotFound();
        $this->as($this->brand->user)->getJson('/api/v1/house/team')->assertJsonPath('invites.0.expired', true);
        $this->deleteJson("/api/v1/house/team/invites/$id")->assertOk()->assertJsonCount(0, 'invites');
    }

    public function test_a_creators_address_cannot_join_and_only_they_are_told(): void
    {
        $creator = $this->makeInfluencer()->user;
        $this->assertNull($this->invited($creator->email));
        $this->as($this->brand->user)->getJson('/api/v1/house/team')->assertJsonPath('invites.0.email', $creator->email);
        Mail::assertSent(TeamInviteMail::class, fn (TeamInviteMail $m) => $m->hasTo($creator->email) && str_contains($m->render(), 'one login is for one account') && ! str_contains($m->render(), 'Join the team'));

        // An address that becomes a creator's after it was invited can't use the link either.
        $token = $this->invited('later@example.test');
        $this->makeInfluencer()->user->forceFill(['email' => 'later@example.test'])->save();
        $this->getJson("/api/v1/team/invitation/$token")->assertNotFound();
        $this->postJson('/api/v1/team/accept', ['token' => $token, 'name' => 'Later'])->assertNotFound();
    }

    public function test_everybody_in_the_team_works_as_the_brand_and_the_other_side_only_sees_the_brand(): void
    {
        $ana = $this->member('Ana Reis');
        $c = $this->booking();
        $creator = $c->influencer->user;

        $this->as($ana, $this->brand)->getJson('/api/v1/collaborations?filter=requests')->assertOk();
        $this->getJson('/api/v1/collaborations/'.$c->code)->assertOk();
        $this->postJson("/api/v1/collaborations/{$c->code}/accept")->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame('Ana Reis', $c->events()->whereNotNull('person_name')->sole()->person_name);
        $message = $this->postJson("/api/v1/collaborations/{$c->code}/messages", ['body' => 'See you on Friday!'])->assertSuccessful()->json('id');

        // Everybody else reads the first name of whoever wrote it (user decision 2026-12-30); Ana herself sees her own.
        $this->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk()->assertJsonPath('messages.0.author', null)->assertJsonPath('messages.0.mine', true)->assertJsonPath('messages.0.changeable', true);
        $this->as($this->brand->user)->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk()->assertJsonPath('messages.0.author', 'Ana')->assertJsonPath('messages.0.mine', true)->assertJsonPath('messages.0.changeable', false);
        $this->patchJson("/api/v1/messages/$message", ['body' => 'Changed'])->assertForbidden();
        $this->as($creator)->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk()->assertJsonPath('messages.0.author', 'Ana')->assertJsonPath('messages.0.mine', false);
        $this->assertStringNotContainsString('Ana', $this->getJson('/api/v1/collaborations/'.$c->code)->getContent());
        $this->assertStringNotContainsString('Ana', $this->getJson('/api/v1/notifications')->getContent());
    }

    public function test_the_booking_says_who_scanned_the_card_to_the_brand_alone(): void
    {
        $ana = $this->member('Ana Reis');
        $c = $this->booking();
        app(CollaborationMachine::class)->accept($c->fresh(), $this->brand->user);
        $creator = $c->influencer->user;
        $this->travelTo($c->slot->starts_at->copy()->subHour());

        $this->as($ana, $this->brand)->postJson('/api/v1/house/scan', ['collaboration_id' => $c->id, 'card' => $creator->code])->assertOk()->assertJsonPath('checked_in_by', 'Ana Reis');
        $this->as($this->brand->user)->getJson('/api/v1/collaborations/'.$c->code)->assertJsonPath('checked_in_by', 'Ana Reis');
        $this->as($creator)->getJson('/api/v1/collaborations/'.$c->code)->assertJsonPath('checked_in_by', null);
    }

    public function test_a_persons_locations_decide_what_they_hear_about(): void
    {
        [$centre, $beach] = [$this->place('Centre street 1'), $this->place('Beach road 2')];
        $ana = $this->member('Ana Reis', [$beach->id]);
        $rui = $this->member('Rui Matos');
        $this->as($this->brand->user)->getJson('/api/v1/house/team')->assertJsonPath('members.1.all_locations', false)->assertJsonPath('members.1.location_ids', [$beach->id])->assertJsonPath('members.2.all_locations', true);
        AppNotification::query()->delete();

        $this->booking($centre);
        $this->assertEqualsCanonicalizing([$this->brand->user_id, $rui->id], AppNotification::query()->pluck('user_id')->all());
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->hasTo($rui->email));
        Mail::assertNotSent(NoticeMail::class, fn ($m) => $m->hasTo($ana->email));
        $c = $this->booking($beach);
        $this->assertSame(1, AppNotification::query()->where('user_id', $ana->id)->count());
        // Everybody sees every booking all the same.
        $this->as($ana, $this->brand)->getJson('/api/v1/collaborations?filter=requests')->assertJsonCount(2, 'data');

        // Reading is each person's own.
        $this->postJson('/api/v1/notifications/read')->assertSuccessful();
        $this->getJson('/api/v1/inbox/summary')->assertJsonPath('updates', 0);
        $this->as($rui, $this->brand)->getJson('/api/v1/inbox/summary')->assertJsonPath('updates', 2);

        // A place that goes leaves nobody without any.
        app(CollaborationMachine::class)->decline($c->fresh(), $this->brand->user);
        $this->as($this->brand->user)->deleteJson("/api/v1/house/locations/{$beach->id}")->assertSuccessful();
        $this->assertTrue(TeamMember::query()->where('user_id', $ana->id)->sole()->all_locations);
    }

    public function test_unread_messages_are_emailed_to_those_who_work_there(): void
    {
        [$centre, $beach] = [$this->place('Centre street 1'), $this->place('Beach road 2')];
        [$ana, $rui] = [$this->member('Ana Reis', [$beach->id]), $this->member('Rui Matos', [$centre->id])];
        $c = $this->booking($beach);
        app(CollaborationMachine::class)->accept($c->fresh(), $this->brand->user);
        $this->as($c->influencer->user)->postJson("/api/v1/collaborations/{$c->code}/messages", ['body' => 'Is there parking?'])->assertSuccessful();

        $this->travel(2)->hours();
        $this->artisan('messages:email-unread')->assertSuccessful();
        Mail::assertSent(UnreadMessagesMail::class, fn ($m) => $m->hasTo($ana->email));
        Mail::assertSent(UnreadMessagesMail::class, fn ($m) => $m->hasTo($this->brand->user->email));
        Mail::assertNotSent(UnreadMessagesMail::class, fn ($m) => $m->hasTo($rui->email));
    }

    public function test_what_is_personal_stays_personal(): void
    {
        $ana = $this->member('Ana Reis');
        $this->as($ana, $this->brand)->patchJson('/api/v1/me/preferences', ['theme_mode' => 'light', 'accent_color' => 'pink'])->assertOk()->assertJsonPath('accent_color', 'pink');
        $this->assertSame('pink', $ana->fresh()->accent_color);
        $this->assertNotSame('pink', $this->brand->user->fresh()->accent_color);

        $this->getJson('/api/v1/account')->assertJsonPath('own_name', 'Ana Reis')->assertJsonPath('contact_name', 'Sofia Almeida')->assertJsonPath('has_password', false);
        $this->patchJson('/api/v1/account', ['own_name' => 'Ana R.'])->assertOk()->assertJsonPath('own_name', 'Ana R.');
        $this->assertSame(['Ana R.', 'Sofia Almeida'], [$ana->fresh()->name, $this->brand->fresh()->user->name]);

        // Their own sign-ins, and a support request of their own that names the brand.
        $this->getJson('/api/v1/account/sign-ins')->assertOk()->assertJsonCount($ana->tokens()->count(), 'data');
        $code = $this->postJson('/api/v1/support/tickets', ['body' => 'Please help me with the scanner.'])->assertSuccessful()->json('data.code') ?? SupportTicket::query()->value('code');
        $ticket = SupportTicket::query()->sole();
        $this->assertSame([$ana->id, $this->brand->id, 'Ana R. (Harbour Kitchen)'], [$ticket->user_id, $ticket->brand_profile_id, $ticket->from()]);
        $this->as($this->brand->user)->getJson('/api/v1/support/tickets/'.$code)->assertNotFound();
        $this->as($ana, $this->brand)->getJson('/api/v1/support/tickets/'.$code)->assertOk();
    }

    public function test_only_whoever_opened_the_brand_pauses_or_ends_it_and_the_others_can_leave(): void
    {
        $ana = $this->member('Ana Reis');
        $this->as($ana, $this->brand)->postJson('/api/v1/account/pause')->assertForbidden()->assertJsonPath('error.code', 'only_main')->assertJsonPath('error.message', 'Only Sofia Almeida can do this: they own the brand.');
        $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertForbidden();
        $this->assertNotNull($this->brand->fresh());

        $seat = fn (User $u) => TeamMember::query()->where('user_id', $u->id)->value('id');
        TeamMember::query()->whereKey($seat($ana))->update(['role' => 'manager']);
        // Nobody takes out whoever opened it, or themselves.
        $this->deleteJson('/api/v1/house/team/'.$seat($this->brand->user))->assertStatus(409)->assertJsonPath('error.code', 'main_stays');
        $this->deleteJson('/api/v1/house/team/'.$seat($ana))->assertNotFound();
        $this->as($this->brand->user)->postJson('/api/v1/me/leave-team')->assertStatus(409)->assertJsonPath('error.code', 'main_stays');

        // Leaving the only team ends the login.
        $this->as($ana, $this->brand)->postJson('/api/v1/me/leave-team')->assertOk()->assertJsonPath('signed_in', false);
        $this->assertNull($ana->fresh());
        $this->as($this->brand->user)->getJson('/api/v1/house/team')->assertJsonCount(1, 'members');

        // Taken out: signed out everywhere at once.
        $rui = $this->member('Rui Matos');
        $token = $rui->createToken('iPhone')->plainTextToken;
        $this->as($this->brand->user)->deleteJson('/api/v1/house/team/'.$seat($rui))->assertOk()->assertJsonCount(1, 'members');
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_staff_do_the_daily_work_and_managers_the_rest(): void
    {
        $place = $this->place('Brivibas iela 1');
        $ana = $this->member('Ana Reis');
        $seat = TeamMember::query()->where('user_id', $ana->id)->sole();
        $this->assertSame('staff', $seat->role);

        $this->as($ana, $this->brand)->getJson('/api/v1/me')->assertOk()->assertJsonPath('access', 'staff')->assertJsonPath('main', false);
        foreach (['/house/desk', '/house/options', '/house/locations', '/house/club', '/house/invitations', '/collaborations', '/inbox', '/account'] as $page) {
            $this->getJson("/api/v1$page")->assertOk();
        }
        foreach ([['get', '/house/team'], ['post', '/house/team/invites'], ['patch', "/house/team/$seat->id"], ['get', '/house/plan'], ['post', '/house/plan/checkout'],
            ['post', '/house/locations'], ['delete', "/house/locations/$place->id"], ['put', "/house/locations/$place->id/hours"], ['put', '/account/socials'], ['put', '/account/about'],
            ['put', '/account/photos/order'], ['put', '/account/niches'], ['post', '/me/setup'], ['post', "/house/team/$seat->id/owner"]] as [$verb, $path]) {
            $refused = $this->json($verb, "/api/v1$path");
            $this->assertSame(403, $refused->status(), "$verb $path");
            $this->assertContains($refused->json('error.code'), ['managers_only', 'only_main'], "$verb $path");
        }
        $this->patchJson('/api/v1/account', ['business_name' => 'Mine now', 'own_name' => 'Ana R.'])->assertOk();
        $this->assertSame('Harbour Kitchen', $this->brand->fresh()->business_name);
        $this->assertSame('Ana R.', $ana->fresh()->name);

        // What is about the plan reaches the managers alone.
        AppNotification::send($this->brand->user, 'plan_ending', 'Your free time ends soon');
        $this->assertSame([$this->brand->user_id], AppNotification::query()->where('type', 'plan_ending')->pluck('user_id')->all());

        $this->as($this->brand->user)->patchJson("/api/v1/house/team/$seat->id", ['access' => 'manager'])->assertOk()->assertJsonPath('members.1.access', 'manager')->assertJsonPath('members.0.access', 'owner');
        $this->as($ana, $this->brand)->getJson('/api/v1/house/team')->assertOk();
        // Nobody changes what they may do themselves, nor the owner.
        $this->patchJson("/api/v1/house/team/$seat->id", ['access' => 'staff'])->assertNotFound();
        $main = TeamMember::query()->where('main', true)->sole();
        $this->patchJson("/api/v1/house/team/$main->id", ['access' => 'staff'])->assertStatus(409)->assertJsonPath('error.code', 'main_stays');
        $this->postJson("/api/v1/house/team/$seat->id/owner", ['password' => 'x'])->assertForbidden()->assertJsonPath('error.code', 'only_main');
    }

    public function test_the_owner_hands_the_brand_on_and_goes_on_as_a_manager(): void
    {
        $sofia = $this->brand->user;
        $sofia->forceFill(['password' => 'her own words', 'password_set_at' => now()])->save();
        $email = $sofia->email;
        $ana = $this->member('Ana Reis');
        $booking = $this->booking();
        $seat = TeamMember::query()->where('user_id', $ana->id)->sole();

        $this->as($sofia)->postJson("/api/v1/house/team/$seat->id/owner", ['password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson("/api/v1/house/team/$seat->id/owner", ['password' => 'her own words'])->assertOk()->assertExactJson(['handed_over' => true, 'signed_in' => false]);

        $person = User::findByEmail($email);
        $this->assertFalse($person->is($sofia), 'a login of her own');
        $this->assertSame('team', $person->account_type);
        $this->assertTrue(Hash::check('her own words', $person->password));
        $this->assertNull($sofia->fresh()->email, 'the account is the brand alone');
        $this->assertSame(0, $sofia->tokens()->count());

        $this->as($person, $this->brand)->getJson('/api/v1/me')->assertOk()->assertJsonPath('access', 'manager')->assertJsonPath('display_name', 'Harbour Kitchen')->assertJsonPath('name', 'Sofia Almeida');
        $this->getJson("/api/v1/collaborations/$booking->code")->assertOk();
        $this->as($ana, $this->brand)->getJson('/api/v1/me')->assertJsonPath('access', 'owner')->assertJsonPath('main', true);
        $this->assertSame($ana->id, Team::main($this->brand->fresh())->id);

        // She can leave now, and is gone with her last brand; and the brand goes on.
        $this->as($person, $this->brand)->postJson('/api/v1/me/leave-team')->assertOk()->assertJsonPath('signed_in', false);
        $this->assertNull($person->fresh());
        $this->assertNotNull($this->brand->fresh());

        // Handed on again, from a login that was never the brand's account: that one stays signed in.
        $leo = $this->member('Leo Berzins');
        $ana->forceFill(['password' => 'hers', 'password_set_at' => now()])->save();
        $this->as($ana, $this->brand)->postJson('/api/v1/house/team/'.TeamMember::query()->where('user_id', $leo->id)->value('id').'/owner', ['password' => 'hers'])->assertOk()->assertJsonPath('signed_in', true);
        $this->as($ana, $this->brand)->getJson('/api/v1/me')->assertJsonPath('access', 'manager');
    }

    public function test_a_brand_cannot_touch_another_brands_team(): void
    {
        $this->invited('ana@example.test');
        $invite = TeamInvite::query()->value('id');
        $rui = $this->member('Rui Matos');
        $seat = TeamMember::query()->where('user_id', $rui->id)->value('id');
        $other = $this->makeBrand();
        $theirs = $this->place('Elsewhere 1');

        $this->as($other->user)->postJson("/api/v1/house/team/invites/$invite/resend")->assertNotFound();
        $this->deleteJson("/api/v1/house/team/invites/$invite")->assertNotFound();
        $this->patchJson("/api/v1/house/team/$seat", ['location_ids' => null])->assertNotFound();
        $this->deleteJson("/api/v1/house/team/$seat")->assertNotFound();
        $this->postJson('/api/v1/house/team/invites', ['email' => 'x@example.test', 'location_ids' => [$theirs->id]])->assertStatus(422);
        $this->getJson('/api/v1/house/team')->assertJsonCount(1, 'members')->assertJsonCount(0, 'invites');
        // Creators have no team, and no other brands.
        $this->as($this->makeInfluencer()->user)->getJson('/api/v1/house/team')->assertForbidden();
        $this->postJson('/api/v1/me/brands', ['business_name' => 'Mine'])->assertForbidden();
        $this->postJson('/api/v1/me/leave-team')->assertForbidden();
    }

    public function test_one_login_is_for_one_brand_while_several_are_switched_off(): void
    {
        $sofia = $this->brand->user;
        $this->as($sofia, $this->brand)->getJson('/api/v1/me')->assertJsonPath('several_brands', false)->assertJsonCount(1, 'brands');
        $this->postJson('/api/v1/me/brands', ['business_name' => 'Rooftop 22'])->assertForbidden()->assertJsonPath('error.code', 'one_brand');
        $this->assertSame(1, BrandProfile::query()->count());

        // Whoever has a brand can't join a second one: only they are told.
        $own = $this->makeBrand();
        $lena = $own->user;
        $this->assertNull($this->invited($lena->email));
        Mail::assertSent(TeamInviteMail::class, fn (TeamInviteMail $m) => $m->hasTo($lena->email) && ! str_contains($m->render(), 'Join the team'));
        // Nor with a link from before they had one.
        $token = $this->invited('lena@example.test');
        $lena->forceFill(['email' => 'lena@example.test'])->save();
        $this->postJson('/api/v1/team/accept', ['token' => $token])->assertNotFound();

        // Somebody who had two before sees the one used last; the other one waits, untouched.
        TeamMember::query()->create(['brand_profile_id' => $own->id, 'user_id' => $sofia->id, 'main' => false]);
        $theirs = $this->booking(brand: $own);
        $sofia->forceFill(['current_brand_id' => $this->brand->id])->save();
        $this->as($sofia->fresh())->getJson('/api/v1/me')->assertJsonPath('display_name', 'Harbour Kitchen')->assertJsonCount(1, 'brands');
        $this->getJson('/api/v1/collaborations/'.$theirs->code)->assertNotFound();
        $this->postJson('/api/v1/me/brand', ['brand' => $own->user->code])->assertNotFound();
        $this->getJson('/api/v1/inbox/summary')->assertJsonPath('elsewhere', 0);
        $this->as($sofia->fresh(), $own)->getJson('/api/v1/collaborations')->assertStatus(409)->assertJsonPath('error.code', 'brand_gone');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('display_name', 'Harbour Kitchen');

        config(['membership.several_brands' => true]);
        $this->as($sofia->fresh())->getJson('/api/v1/me')->assertJsonPath('several_brands', true)->assertJsonCount(2, 'brands');
    }

    public function test_one_login_works_for_several_brands_and_never_mixes_them(): void
    {
        config(['membership.several_brands' => true]);
        // Lena has a brand of her own and works for Harbour Kitchen too.
        $own = $this->makeBrand();
        $lena = $own->user;
        $token = $this->invited($lena->email);
        $this->flushHeaders();
        $this->getJson("/api/v1/team/invitation/$token")->assertJsonPath('known', true);
        $this->postJson('/api/v1/team/accept', ['token' => $token, 'device_name' => 'iPhone'])->assertOk()->assertJsonPath('user.display_name', 'Harbour Kitchen')->assertJsonCount(2, 'user.brands');
        [$here, $there] = [$this->booking(), $this->booking(brand: $own)];

        // The brand the app shows decides.
        $this->as($lena, $this->brand)->getJson('/api/v1/me')->assertJsonPath('display_name', 'Harbour Kitchen')->assertJsonPath('main', false);
        $this->getJson('/api/v1/collaborations?filter=requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $here->code);
        $this->getJson('/api/v1/notifications')->assertJsonCount(1, 'waiting')->assertJsonPath('waiting.0.code', $here->code)->assertJsonPath('unread', 1);
        $this->getJson('/api/v1/inbox/summary')->assertJsonPath('updates', 1)->assertJsonPath('elsewhere', 1);
        $this->as($lena, $own)->getJson('/api/v1/collaborations?filter=requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $there->code);

        // A link into the other one says which; nothing happens for the wrong brand.
        $this->postJson("/api/v1/collaborations/{$here->code}/accept")->assertStatus(409)
            ->assertJsonPath('error.code', 'other_brand')->assertJsonPath('error.context.brand', $this->brand->user->code)->assertJsonPath('error.context.name', 'Harbour Kitchen');
        $this->assertSame('requested', $here->fresh()->status->value);
        // Without the header (a picture, an old build) it is simply the right one.
        $this->as($lena)->getJson('/api/v1/collaborations/'.$here->code)->assertOk()->assertJsonPath('code', $here->code);

        // Changing over is remembered for the next sign-in.
        $this->postJson('/api/v1/me/brand', ['brand' => $own->user->code])->assertOk()->assertJsonPath('display_name', $own->business_name)->assertJsonPath('main', true);
        $this->as($lena->fresh())->getJson('/api/v1/me')->assertJsonPath('display_name', $own->business_name);
        $this->postJson('/api/v1/me/brand', ['brand' => $this->makeBrand()->user->code])->assertNotFound();

        // Taken out of a team while the app still shows it.
        TeamMember::query()->where(['user_id' => $lena->id, 'brand_profile_id' => $this->brand->id])->sole()->delete();
        $this->as($lena, $this->brand)->getJson('/api/v1/collaborations')->assertStatus(409)->assertJsonPath('error.code', 'brand_gone');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('display_name', $own->business_name)->assertJsonCount(1, 'brands');
    }

    public function test_somebody_with_several_brands_reads_which_one_an_email_is_about(): void
    {
        config(['membership.several_brands' => true]);
        $own = $this->makeBrand();
        $this->flushHeaders();
        $this->postJson('/api/v1/team/accept', ['token' => $this->invited($own->user->email), 'device_name' => 'iPhone'])->assertOk();
        $c = $this->booking();
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->hasTo($own->user->email) && $m->facts['Brand'] === 'Harbour Kitchen');
        // With one brand there is nothing to tell apart.
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->hasTo($this->brand->user->email) && ! isset($m->facts['Brand']));

        app(CollaborationMachine::class)->accept($c->fresh(), $this->brand->user);
        $this->as($c->influencer->user)->postJson("/api/v1/collaborations/{$c->code}/messages", ['body' => 'Is there parking?'])->assertSuccessful();
        $this->travel(2)->hours();
        $this->artisan('messages:email-unread')->assertSuccessful();
        Mail::assertSent(UnreadMessagesMail::class, fn ($m) => $m->hasTo($own->user->email) && str_ends_with($m->envelope()->subject, 'wrote to Harbour Kitchen'));
        Mail::assertSent(UnreadMessagesMail::class, fn ($m) => $m->hasTo($this->brand->user->email) && str_ends_with($m->envelope()->subject, 'wrote to you'));
    }

    public function test_a_login_opens_another_brand_which_sets_itself_up_and_waits_like_the_first(): void
    {
        config(['membership.several_brands' => true]);
        $sofia = $this->brand->user;
        $answer = $this->as($sofia, $this->brand)->postJson('/api/v1/me/brands', ['business_name' => 'Rooftop 22'])->assertCreated()
            ->assertJsonPath('display_name', 'Rooftop 22')->assertJsonPath('main', true)->assertJsonPath('email', $sofia->email)
            ->assertJsonPath('setup', ['photo', 'location', 'contact'])->assertJsonCount(2, 'brands');
        $second = BrandProfile::query()->where('business_name', 'Rooftop 22')->sole();
        $this->assertNull($second->user->email);
        $this->assertSame($second->user->code, $answer->json('code'));
        $this->assertSame('Sofia Almeida', $second->contact_name);

        // It has its own setup and our approval ahead; the first one goes on as before.
        $second->forceFill(['profile_image' => 'x.webp', 'contact_phone' => '+37120000000'])->save();
        $this->place('Roof 22', $second);
        foreach (['photo', 'location', 'contact'] as $step) {
            $this->as($sofia, $second)->postJson('/api/v1/me/setup', ['step' => $step])->assertOk();
        }
        $this->getJson('/api/v1/me')->assertJsonPath('setup', [])->assertJsonPath('brand_waiting', true);
        $this->assertDatabaseHas('membership_requests', ['type' => 'brand', 'business_name' => 'Rooftop 22', 'email' => strtolower($sofia->email), 'user_id' => $second->user_id]);
        $this->as($sofia, $this->brand)->getJson('/api/v1/me')->assertJsonPath('setup', [])->assertJsonPath('brand_waiting', false);

        // Notices about the second reach the same person.
        AppNotification::send($second->user, 'brand_approved', 'Your brand is approved', 'Go ahead.');
        $this->assertSame([$sofia->id, $second->id], [AppNotification::query()->latest('id')->value('user_id'), AppNotification::query()->latest('id')->value('brand_profile_id')]);
    }

    public function test_ending_one_brand_leaves_the_login_with_the_other(): void
    {
        config(['membership.several_brands' => true]);
        $sofia = $this->brand->user;
        $sofia->forceFill(['password' => Hash::make('password')])->save();
        $this->as($sofia, $this->brand)->postJson('/api/v1/me/brands', ['business_name' => 'Rooftop 22'])->assertCreated();
        $second = BrandProfile::query()->where('business_name', 'Rooftop 22')->sole();
        $ana = $this->member('Ana Reis', brand: $this->brand);

        // The first one, whose account is the login itself.
        $this->as($sofia, $this->brand)->postJson('/api/v1/account/delete', ['password' => 'password', 'reason' => 'We closed'])->assertOk()->assertJsonPath('signed_in', true);
        $this->assertNull(BrandProfile::query()->find($this->brand->id));
        $this->assertNull($ana->fresh(), 'who worked only for it goes with it');
        $this->assertDatabaseHas('cancelled_cards', ['name' => 'Harbour Kitchen', 'email' => $sofia->email]);
        $sofia->refresh();
        $this->assertSame(['team', null], [$sofia->account_type, $sofia->username]);
        $this->as($sofia)->getJson('/api/v1/me')->assertOk()->assertJsonPath('display_name', 'Rooftop 22')->assertJsonCount(1, 'brands')->assertJsonPath('main', true);

        // And the last one, whose account has no login: the person goes too.
        $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertOk()->assertJsonPath('signed_in', false);
        $this->assertNull(BrandProfile::query()->find($second->id));
        $this->assertNull(User::findByEmail($sofia->email));
        $this->assertSame(2, CancelledCard::query()->where('email', $sofia->email)->count());
    }

    public function test_pausing_signs_the_whole_team_out_and_the_first_who_returns_brings_the_brand_back(): void
    {
        $ana = $this->member('Ana Reis');
        $token = $ana->createToken('iPhone')->plainTextToken;
        $this->as($this->brand->user)->postJson('/api/v1/account/pause')->assertOk();
        $this->flushHeaders();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->flushHeaders();
        $ana->forceFill(['password' => Hash::make('password'), 'password_set_at' => now()])->save();
        $this->postJson('/api/v1/auth/login', ['email' => $ana->email, 'password' => 'password', 'device_name' => 'iPhone'])->assertOk()->assertJsonPath('user.display_name', 'Harbour Kitchen')->assertJsonPath('user.welcome_back', true);
        $this->assertNull($this->brand->user->fresh()->paused_at);
    }

    public function test_a_suspended_brand_shuts_its_team_out_and_a_suspended_person_only_themselves(): void
    {
        config(['membership.several_brands' => true]);
        $ana = $this->member('Ana Reis');
        $headers = ['X-App-Version' => '9.0.0'];
        $this->brand->user->forceFill(['suspended_at' => now()])->save();
        $this->as($ana, $this->brand)->withHeaders($headers)->getJson('/api/v1/collaborations')->assertForbidden();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('suspended', true);

        // With another brand she can go on working there.
        $second = $this->makeBrand();
        TeamMember::query()->create(['brand_profile_id' => $second->id, 'user_id' => $ana->id]);
        $this->postJson('/api/v1/me/brand', ['brand' => $second->user->code])->assertOk()->assertJsonPath('suspended', false);
        $this->as($ana, $second)->withHeaders($headers)->getJson('/api/v1/collaborations')->assertOk();

        $this->brand->user->forceFill(['suspended_at' => null])->save();
        $ana->forceFill(['suspended_at' => now()])->save();
        $this->as($ana, $this->brand)->withHeaders($headers)->getJson('/api/v1/collaborations')->assertForbidden();
        $this->as($this->brand->user, $this->brand)->getJson('/api/v1/collaborations')->assertOk();
    }

    public function test_the_download_holds_the_brand_for_whoever_opened_it_and_only_their_own_for_the_others(): void
    {
        $ana = $this->member('Ana Reis');
        $c = $this->booking();
        app(CollaborationMachine::class)->accept($c->fresh(), $this->brand->user);
        $this->as($ana, $this->brand)->postJson("/api/v1/collaborations/{$c->code}/messages", ['body' => 'Written by Ana'])->assertSuccessful();

        $sections = function (): array {
            $file = $this->get('/api/v1/account/export')->assertOk()->baseResponse->getFile()->getPathname();
            $zip = new \ZipArchive;
            $zip->open($file);
            $data = json_decode($zip->getFromName('data.json'), true);
            $zip->close();

            return $data;
        };
        $hers = $sections();
        $this->assertSame(['Ana Reis', ['Harbour Kitchen']], [$hers['Account']['Name'], $hers['Account']['Works for']]);
        $this->assertArrayNotHasKey('Bookings and requests', $hers);
        $this->assertSame('Written by Ana', $hers['Messages you wrote for a brand'][0]['Message']);

        $this->as($this->brand->user, $this->brand);
        $theirs = $sections();
        $this->assertCount(1, $theirs['Bookings and requests']);
        $this->assertCount(2, $theirs['Team']);
    }

    public function test_a_team_has_a_size(): void
    {
        for ($i = 0; $i < Team::MAX - 1; $i++) {
            TeamMember::query()->create(['brand_profile_id' => $this->brand->id, 'user_id' => $this->makeUser('team', ['username' => null])->id]);
        }
        $this->as($this->brand->user)->postJson('/api/v1/house/team/invites', ['email' => 'one@example.test'])->assertStatus(409)->assertJsonPath('error.code', 'team_full');
    }
}
