<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Status;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Messaging\ThreadService;
use App\Domain\Trust\Block;
use App\Domain\Trust\Report;
use App\Mail\AdminNoticeMail;
use App\Mail\ReportMail;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Reporting and blocking other members, and what our team decides (user decision 2026-12-25). */
class ReportsAndBlocksTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private OfferSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = $this->makeBrand();
        $this->creator = $this->makeInfluencer();
        $this->offer = $this->makeOffer($this->brand);
        $this->slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 3, 'party_size_max' => 2]);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    private function booking(): Collaboration
    {
        return app(CollaborationMachine::class)->request($this->creator->fresh(), $this->offer, $this->slot);
    }

    private function admin(string $role = 'owner'): User
    {
        $this->app['auth']->forgetGuards();

        return $this->makeUser('admin', ['account_status' => 1, 'admin_role' => $role, 'email' => $role.'@example.test']);
    }

    // ---- reports --------------------------------------------------------

    public function test_a_guest_reports_a_profile_with_a_name_and_an_address(): void
    {
        $admin = $this->admin();
        $body = ['subject' => 'profile', 'username' => $this->creator->user->username, 'reason' => 'fake'];
        $this->postJson('/api/v1/reports', $body)->assertStatus(422)->assertJsonValidationErrors(['name', 'email']);
        $this->postJson('/api/v1/reports', [...$body, 'reason' => 'other', 'name' => 'Zane', 'email' => 'zane@example.test'])->assertStatus(422)->assertJsonValidationErrors('details');
        $this->postJson('/api/v1/reports', [...$body, 'name' => 'Zane', 'email' => 'zane@example.test', 'details' => 'These are my photos.'])->assertCreated()->assertJsonPath('email', 'zane@example.test');
        // Only members see invitations and conversations, so only they report them.
        $this->postJson('/api/v1/reports', ['subject' => 'invitation', 'code' => $this->offer->code, 'reason' => 'scam', 'name' => 'Zane', 'email' => 'zane@example.test'])->assertUnauthorized();
        $this->postJson('/api/v1/reports', [...$body, 'username' => 'nobody-here', 'name' => 'Zane', 'email' => 'zane@example.test'])->assertNotFound();

        $report = Report::query()->sole();
        $this->assertSame([$this->creator->user_id, null, 'Zane', 'open'], [$report->reported_user_id, $report->reporter_user_id, $report->reporter_name, $report->status]);
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo('zane@example.test') && str_contains($m->render(), 'We got your report'));
        Mail::assertSent(AdminNoticeMail::class, fn ($m) => $m->hasTo($admin->email) && str_contains($m->render(), 'These are my photos.'));
    }

    public function test_members_report_invitations_and_their_own_conversations(): void
    {
        $c = $this->booking();
        $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => 'invitation', 'code' => $this->offer->code, 'reason' => 'false'])->assertCreated();
        $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => 'conversation', 'code' => $c->code, 'reason' => 'abuse'])->assertCreated();
        $this->as($this->brand->user)->postJson('/api/v1/reports', ['subject' => 'conversation', 'code' => $c->code, 'reason' => 'abuse'])->assertCreated();
        $this->assertSame([$this->brand->user_id, $this->brand->user_id, $this->creator->user_id], Report::query()->orderBy('id')->pluck('reported_user_id')->all());

        // Not their own, and not someone else's conversation.
        $this->as($this->brand->user)->postJson('/api/v1/reports', ['subject' => 'invitation', 'code' => $this->offer->code, 'reason' => 'false'])->assertStatus(422);
        $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => 'profile', 'username' => $this->creator->user->username, 'reason' => 'false'])->assertStatus(422);
        $this->as($this->makeInfluencer()->user)->postJson('/api/v1/reports', ['subject' => 'conversation', 'code' => $c->code, 'reason' => 'abuse'])->assertNotFound();
        $this->assertSame(3, Report::query()->count());
    }

    public function test_an_admin_dismisses_or_warns_once_and_both_sides_hear_what_concerns_them(): void
    {
        $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => 'invitation', 'code' => $this->offer->code, 'reason' => 'false', 'details' => 'The dinner was a coffee.'])->assertCreated();
        $report = Report::query()->sole();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('report');
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk()->assertSee('False or misleading');
        $this->actingAs($admin)->get(route('admin.reports.show', $report))->assertOk()->assertSee('The dinner was a coffee.')->assertSee($this->brand->business_name);

        $this->actingAs($admin)->post(route('admin.reports.warn', $report), ['note' => 'No'])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('admin.reports.warn', $report), ['note' => 'Your invitation promises a dinner you did not serve.'])->assertSessionHas('admin_success');
        $this->actingAs($admin)->post(route('admin.reports.dismiss', $report))->assertSessionHas('admin_error');
        $this->assertSame(['warned', $admin->id], [$report->fresh()->status, $report->fresh()->decided_by]);

        // The brand gets the words and how to object; who reported it hears only that something was done.
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo($this->brand->user->email) && str_contains($m->render(), 'a dinner you did not serve') && str_contains($m->render(), 'look at it again') && ! str_contains($m->render(), $this->creator->user->displayName()));
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo($this->creator->user->email) && str_contains($m->render(), 'took action') && ! str_contains($m->render(), 'a dinner you did not serve'));
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->brand->user_id, 'type' => 'warning']);

        $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => 'profile', 'username' => $this->brand->user->username, 'reason' => 'scam'])->assertCreated();
        $second = Report::query()->latest('id')->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.reports.dismiss', $second))->assertSessionHas('admin_success');
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo($this->creator->user->email) && str_contains($m->render(), 'nothing changes'));
        $this->actingAs($admin)->get(route('admin.reports.index', ['state' => 'decided']))->assertOk()->assertSee('Dismissed')->assertSee('Warned');
        $this->actingAs($admin)->get(route('admin.users.edit', $this->brand->user))->assertOk()->assertSee('Reports and blocks');
    }

    public function test_removing_takes_away_the_photo_the_invitation_or_the_messages(): void
    {
        $c = $this->booking();
        app(CollaborationMachine::class)->accept($c, $this->brand->user);
        app(ThreadService::class)->send($c->fresh(), $this->brand->user, 'Something nasty');
        app(ThreadService::class)->send($c->fresh(), $this->creator->user, 'Please stop');
        $this->brand->forceFill(['profile_image' => 'storage/brands/a.webp'])->save();
        foreach ([['conversation', 'code', $c->code], ['profile', 'username', $this->brand->user->username], ['invitation', 'code', $this->offer->code]] as [$subject, $key, $value]) {
            $this->as($this->creator->user)->postJson('/api/v1/reports', ['subject' => $subject, $key => $value, 'reason' => 'abuse'])->assertCreated();
        }
        [$conversation, $profile, $invitation] = Report::query()->orderBy('id')->get()->all();
        $admin = $this->admin();
        $note = ['note' => 'This breaks our terms.'];

        $this->actingAs($admin)->get(route('admin.reports.show', $conversation))->assertOk()->assertSee('Something nasty')->assertSee('Please stop');
        $this->actingAs($admin)->post(route('admin.reports.remove', $conversation), $note)->assertSessionHas('admin_success');
        $this->assertTrue(CollabMessage::query()->where('sender_user_id', $this->brand->user_id)->sole()->isGone());
        $this->assertFalse(CollabMessage::query()->where('sender_user_id', $this->creator->user_id)->sole()->isGone());

        $this->actingAs($admin)->post(route('admin.reports.remove', $profile), [...$note, 'what' => ['photos', 'texts']])->assertSessionHas('admin_success');
        $this->assertNull($this->brand->fresh()->profile_image);
        $this->as($this->brand->user)->getJson('/api/v1/me')->assertJsonPath('setup', ['photo']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.reports.remove', $invitation), $note)->assertSessionHas('admin_success');
        $this->assertNull(Offer::query()->find($this->offer->id));
        // The report stays, without what it was about.
        $this->actingAs($admin)->get(route('admin.reports.show', $invitation))->assertOk()->assertSee('The invitation is gone.');
    }

    public function test_suspending_from_a_report_can_call_off_the_open_bookings(): void
    {
        $c = $this->booking();
        app(CollaborationMachine::class)->accept($c, $this->brand->user);
        $this->as($this->brand->user)->postJson('/api/v1/reports', ['subject' => 'conversation', 'code' => $c->code, 'reason' => 'scam'])->assertCreated();
        $report = Report::query()->sole();
        $note = ['note' => 'You asked a brand for money.', 'cancel_bookings' => '1'];

        // Support looks and warns, but does not suspend.
        $support = $this->admin('support');
        $this->actingAs($support)->get(route('admin.reports.show', $report))->assertOk()->assertDontSee('Suspend the creator');
        $this->actingAs($support)->post(route('admin.reports.suspend', $report), $note)->assertForbidden();
        $this->actingAs($this->admin())->post(route('admin.reports.suspend', $report), $note)->assertSessionHas('admin_success');

        $this->assertTrue($this->creator->user->fresh()->isSuspended());
        $this->assertSame(Status::Cancelled, $c->fresh()->status);
        Mail::assertSent(ReportMail::class, fn ($m) => $m->hasTo($this->creator->user->email) && $m->hasSubject('Your card has been deactivated'));
    }

    // ---- blocks ---------------------------------------------------------

    public function test_blocking_hides_both_from_each_other(): void
    {
        [$brand, $creator] = [$this->brand->user, $this->creator->user];
        $c = $this->booking();
        $this->as($brand)->postJson("/api/v1/collaborations/{$c->code}/conversation")->assertSuccessful();
        app(ThreadService::class)->send($c->fresh(), $brand, 'Hello');
        $this->as($creator)->getJson('/api/v1/inbox')->assertOk()->assertJsonCount(1, 'data');
        $this->as($creator)->getJson('/api/v1/inbox/summary')->assertJsonPath('messages', 1);

        $this->as($creator)->postJson('/api/v1/blocks', ['username' => $brand->username])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.username', $brand->username);
        // The undecided request between them ends; the brand isn't told why.
        $this->assertSame(Status::Cancelled, $c->fresh()->status);

        foreach ([[$creator, $brand], [$brand, $creator]] as [$one, $other]) {
            $this->as($one)->getJson('/api/v1/profiles/'.$other->username)->assertForbidden()->assertJsonPath('error.code', 'profile_unavailable');
            $this->as($one)->getJson('/api/v1/inbox')->assertOk()->assertJsonCount(0, 'data');
            $this->as($one)->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk()->assertJsonPath('can_send', false);
            $this->as($one)->getJson('/api/v1/inbox/summary')->assertOk()->assertJsonPath('messages', 0);
        }
        $this->as($creator)->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(0, 'data');
        $this->as($creator)->getJson("/api/v1/invitations/{$this->offer->code}")->assertNotFound();
        $this->as($creator)->postJson("/api/v1/invitations/{$this->offer->code}/requests", ['slot_id' => $this->slot->id])->assertStatus(422);
        $this->assertNotContains($creator->username, collect($this->as($brand)->getJson('/api/v1/house/club')->assertOk()->json('data'))->pluck('username'));
        $this->as($brand)->postJson("/api/v1/house/invitations/{$this->offer->code}/invite", ['username' => $creator->username, 'slot_id' => $this->slot->id])->assertStatus(422);

        // Unblocking opens it again. The other side cannot lift it.
        $this->as($brand)->deleteJson('/api/v1/blocks/'.$creator->username)->assertOk();
        $this->assertSame(1, Block::query()->count());
        $this->as($creator)->deleteJson('/api/v1/blocks/'.$brand->username)->assertOk()->assertJsonCount(0, 'data');
        $this->as($creator)->getJson("/api/v1/invitations/{$this->offer->code}")->assertOk();
    }

    public function test_an_upcoming_booking_is_called_off_first(): void
    {
        $c = $this->booking();
        app(CollaborationMachine::class)->accept($c, $this->brand->user);
        $this->as($this->creator->user)->postJson('/api/v1/blocks', ['username' => $this->brand->user->username])->assertStatus(409)->assertJsonPath('error.code', 'open_bookings')->assertJsonPath('error.context.code', $c->code);
        $this->assertSame(0, Block::query()->count());
    }

    public function test_only_the_other_kind_of_member_can_be_blocked(): void
    {
        $this->as($this->creator->user)->postJson('/api/v1/blocks', ['username' => $this->makeInfluencer()->user->username])->assertNotFound();
        $admin = $this->admin();
        $this->as($this->creator->user)->postJson('/api/v1/blocks', ['username' => $admin->username])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/blocks')->assertUnauthorized();
    }
}
