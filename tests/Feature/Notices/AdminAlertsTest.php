<?php

namespace Tests\Feature\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Notices\NoticeKind;
use App\Mail\AdminNoticeMail;
use App\Mail\SupportTicketMail;
use App\Models\BrandProfile;
use App\Domain\Membership\MembershipService;
use App\Models\ContentNiche;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Emails to the admins about what waits for them, each at their own address and with their own switches. */
class AdminAlertsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
        $this->owner = $this->makeUser('admin', ['admin_role' => 'owner']);
    }

    private function told(string $kind): int
    {
        return Mail::sent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->kind === $kind && $mail->hasTo($this->owner->email))->count();
    }

    public function test_an_application_a_contact_message_and_a_support_request_are_emailed_with_a_link(): void
    {
        $support = $this->makeUser('admin', ['admin_role' => 'support']);
        $suspended = $this->makeUser('admin', ['admin_role' => 'owner', 'suspended_at' => now()]);

        $niche = ContentNiche::query()->firstOrCreate(['slug' => 'food'], ['name' => 'Food', 'sort_order' => 1]);
        $riga = Location::forceCreate(['name' => 'Riga', 'country' => 'Latvia', 'country_code' => 'LV', 'population' => 1, 'latitude' => 57, 'longitude' => 24, 'provider' => 'test', 'external_id' => 'riga']);
        app(MembershipService::class)->submit([
            'name' => 'Elena Berzina', 'email' => 'elena@example.test', 'city_id' => $riga->id, 'born_on' => '1995-03-14', 'niche_ids' => [$niche->id], 'languages' => ['lv'],
            'socials' => [['platform' => 'instagram', 'username' => 'elena'], ['platform' => 'x', 'username' => 'elena']],
        ]);
        Mail::assertSent(AdminNoticeMail::class, function (AdminNoticeMail $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('/admin/membership/', $html);
            $this->assertStringContainsString('Riga', $html);
            $this->assertStringContainsString('/admin/security#emails', $html);

            return $mail->hasTo($this->owner->email) && $mail->hasSubject('Elena Berzina asks to join');
        });
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasTo($support->email));
        Mail::assertNotSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasTo($suspended->email));

        $this->postJson('/api/v1/contact', ['name' => 'Ana', 'email' => 'ana@example.test', 'topic' => 'creator', 'message' => 'How do I join the club, please?'])->assertStatus(202);
        $this->assertSame(1, $this->told('contact'));
        // The trap for robots: nothing stored, nobody told.
        $this->postJson('/api/v1/contact', ['name' => 'Bot', 'email' => 'bot@example.test', 'topic' => 'creator', 'message' => 'Cheap followers for everybody', 'website' => 'https://spam.example'])->assertStatus(202);
        $this->assertSame(1, $this->told('contact'));

        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->postJson('/api/v1/support/tickets', ['body' => 'My card will not open.'])->assertCreated();
        Mail::assertSent(SupportTicketMail::class, 2);
    }

    public function test_every_admin_turns_their_own_off_and_only_sees_what_their_role_opens(): void
    {
        $support = $this->makeUser('admin', ['admin_role' => 'support']);
        $this->actingAs($this->owner)->get(route('admin.security.index'))->assertOk()->assertSee('Emails to you')->assertSee('New errors on the site or in the app');
        $this->actingAs($support)->get(route('admin.security.index'))->assertOk()->assertSee('Support requests')->assertDontSee('New errors on the site or in the app');

        $this->actingAs($this->owner)->post(route('admin.security.emails'), ['on' => ['applications', 'errors']])->assertSessionHas('admin_success');
        $this->assertTrue(NoticeKind::wants($this->owner->fresh(), 'applications', 'email'));
        $this->assertFalse(NoticeKind::wants($this->owner->fresh(), 'contact', 'email'));
        $this->assertTrue(NoticeKind::wants($support->fresh(), 'contact', 'email'));

        $this->postJson('/api/v1/contact', ['name' => 'Ana', 'email' => 'ana@example.test', 'topic' => 'creator', 'message' => 'How do I join the club, please?'])->assertStatus(202);
        Mail::assertSent(AdminNoticeMail::class, 1);
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasTo($support->email));
    }

    private function booked(BrandProfile $brand, \DateTimeInterface $at): Collaboration
    {
        $offer = $this->makeOffer($brand);
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => $at, 'capacity' => 5, 'party_size_max' => 2]);
        $machine = app(CollaborationMachine::class);

        return $machine->accept($machine->request($this->makeInfluencer(), $offer, $slot), $brand->user);
    }

    public function test_every_third_late_cancellation_of_a_brand_is_reported(): void
    {
        $brand = $this->makeBrand();
        $machine = app(CollaborationMachine::class);
        foreach ([0, 0, 1, 1, 1, 2] as $already) {
            $machine->cancel($this->booked($brand, now()->addHours(5)), $brand->user);
            $this->assertSame($already, $this->told('bookings'));
        }
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasSubject($brand->business_name.' keeps cancelling late') && str_contains($mail->render(), '3 bookings less than 24 hours'));

        // In good time, or by the creator: nobody is told.
        $other = $this->makeBrand();
        foreach (range(1, 3) as $i) {
            $machine->cancel($this->booked($other, now()->addDays(5)), $other->user);
            $late = $this->booked($other, now()->addHours(5));
            $machine->cancel($late, $late->influencer->user);
        }
        $this->assertSame(2, $this->told('bookings'));
    }

    public function test_an_objection_to_a_no_show_is_reported(): void
    {
        $brand = $this->makeBrand();
        $c = $this->booked($brand, now()->addDay());
        $this->travel(3)->days();
        $this->artisan('collaborations:sweep');
        $machine = app(CollaborationMachine::class);
        $machine->answerArrival($c->fresh(), $brand->user, false);
        $this->assertSame(0, $this->told('bookings'));
        $machine->object($c->fresh(), $c->influencer->user, 'I was there from seven, ask the waiter.');
        Mail::assertSent(AdminNoticeMail::class, fn (AdminNoticeMail $mail) => $mail->hasSubject('A no-show needs your decision') && str_contains($mail->render(), 'ask the waiter') && str_contains($mail->render(), "/admin/collaborations/{$c->code}"));
    }
}
