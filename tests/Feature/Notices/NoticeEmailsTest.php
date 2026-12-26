<?php

namespace Tests\Feature\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Notices\EmailSwitch;
use App\Domain\Notices\NoticeKind;
use App\Mail\NoticeMail;
use App\Mail\UnreadMessagesMail;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Emails about bookings and unread messages, and the switches that turn them off. */
class NoticeEmailsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
    }

    private function request(): Collaboration
    {
        $offer = $this->makeOffer($this->makeBrand());
        $slot = OfferSlot::query()->create(['offer_id' => $offer->id, 'starts_at' => now()->addDays(5)->setTime(19, 0), 'capacity' => 5, 'party_size_max' => 2]);

        return app(CollaborationMachine::class)->request($this->makeInfluencer(), $offer, $slot, locationId: $offer->eligibleLocations()->first()->id);
    }

    public function test_a_request_and_its_answer_are_emailed_with_the_booking_in_four_lines(): void
    {
        $c = $this->request();
        $brand = $c->brand->user;

        Mail::assertSent(NoticeMail::class, function (NoticeMail $mail) use ($brand, $c) {
            $html = $mail->render();
            $this->assertStringContainsString('requested a spot', $html);
            $this->assertStringContainsString('Answer the request', $html);
            $this->assertStringContainsString("/requests/{$c->code}", $html);
            $this->assertStringContainsString($c->location->label(), $html);
            $this->assertStringContainsString('Turn these emails off', $html);
            $headers = $mail->headers()->text;
            $this->assertStringContainsString('/api/v1/emails/off?member='.$brand->code, $headers['List-Unsubscribe']);
            $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);

            return $mail->hasTo($brand->email) && $mail->kind === 'requests';
        });

        app(CollaborationMachine::class)->accept($c, $brand);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo($c->influencer->user->email) && $mail->hasSubject($c->brand->business_name.' confirmed your booking'));
        Mail::assertSentCount(2);
    }

    public function test_a_switched_off_kind_a_paused_member_and_an_address_that_cannot_exist_get_no_email(): void
    {
        $member = $this->makeInfluencer()->user;
        $send = fn (string $type = 'v2_confirmed') => AppNotification::send($member->fresh(), $type, 'Harbour confirmed your booking', 'Lunch', '/bookings/CABCD');

        NoticeKind::save($member, ['requests' => ['email' => false]]);
        $send();
        Mail::assertNothingSent();
        $this->assertSame(1, AppNotification::query()->where('user_id', $member->id)->count(), 'it still stands in Updates');
        $send('v2_cancelled');
        Mail::assertSentCount(1);

        // Seen on the spot, or emailed in another way.
        $send('v2_checked_in');
        $send('new_invitation');
        Mail::assertSentCount(1);

        config(['mail.reserved_addresses' => false]);
        $send('v2_cancelled');
        config(['mail.reserved_addresses' => true]);
        $member->forceFill(['paused_at' => now()])->save();
        $send('v2_cancelled');
        Mail::assertSentCount(1);
    }

    public function test_the_app_shows_and_saves_the_switches(): void
    {
        $creator = $this->makeInfluencer()->user;
        Sanctum::actingAs($creator);
        $rows = $this->getJson('/api/v1/me')->assertOk()->json('notifications');
        $this->assertSame(['requests', 'bookings', 'reminders', 'messages', 'invitations', 'tonight', 'news'], array_column($rows, 'kind'));
        $this->assertSame(['kind' => 'requests', 'label' => 'Requests and answers', 'hint' => 'A brand answers your request or invites you.', 'email' => true, 'push' => true], $rows[0]);

        // One switch at a time; the others stay as they are.
        $this->patchJson('/api/v1/me/preferences', ['notifications' => [['kind' => 'messages', 'email' => false]]])->assertOk()->assertJsonPath('notifications.3.email', false)->assertJsonPath('notifications.3.push', true);
        $this->patchJson('/api/v1/me/preferences', ['notifications' => [['kind' => 'messages', 'push' => false], ['kind' => 'reminders', 'push' => false]]])->assertOk()
            ->assertJsonPath('notifications.3.email', false)->assertJsonPath('notifications.3.push', false)->assertJsonPath('notifications.2.push', false)->assertJsonPath('notifications.2.email', true);
        $this->patchJson('/api/v1/me/preferences', ['notifications' => [['kind' => 'errors', 'email' => false]]])->assertStatus(422);
        $this->patchJson('/api/v1/me/preferences', ['theme_mode' => 'light'])->assertOk()->assertJsonPath('notifications.3.email', false);

        // Brands are not told about invitations.
        Sanctum::actingAs($this->makeBrand()->user);
        $this->assertSame(['requests', 'bookings', 'reminders', 'messages', 'news'], array_column($this->getJson('/api/v1/me')->json('notifications'), 'kind'));
    }

    public function test_the_link_in_an_email_turns_its_kind_off_without_logging_in(): void
    {
        $member = $this->makeInfluencer()->user;
        parse_str((string) parse_url(EmailSwitch::url($member, 'reminders'), PHP_URL_QUERY), $link);
        $this->get(EmailSwitch::url($member, 'reminders'))->assertOk();
        $this->assertTrue(NoticeKind::wants($member->fresh(), 'reminders', 'email'), 'opening the page changes nothing by itself');

        $this->postJson('/api/v1/emails/off', $link)->assertOk()->assertExactJson(['kind' => 'reminders', 'label' => 'Reminders']);
        $this->assertFalse(NoticeKind::wants($member->fresh(), 'reminders', 'email'));
        $this->assertTrue(NoticeKind::wants($member->fresh(), 'reminders', 'push'));

        // A mail app's own Unsubscribe: a form post to the same address.
        $this->post(EmailSwitch::oneClick($member, 'messages'), ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertFalse(NoticeKind::wants($member->fresh(), 'messages', 'email'));

        // Someone else's code, or another kind, does not fit the signature.
        $other = $this->makeInfluencer()->user;
        $this->postJson('/api/v1/emails/off', ['member' => $other->code] + $link)->assertStatus(422)->assertJsonPath('error.code', 'invalid_link');
        $this->postJson('/api/v1/emails/off', ['kind' => 'requests'] + $link)->assertStatus(422);
        $this->assertNull($other->fresh()->notification_settings);
    }

    public function test_unread_messages_are_emailed_once_after_an_hour(): void
    {
        $c = $this->request();
        $creator = $c->influencer->user;
        $brand = $c->brand->user;
        $write = function (User $as, string $body) use ($c) {
            Sanctum::actingAs($as);
            $this->postJson("/api/v1/collaborations/{$c->code}/messages", ['body' => $body])->assertCreated();
        };
        Sanctum::actingAs($brand);
        $this->postJson("/api/v1/collaborations/{$c->code}/conversation")->assertSuccessful();
        $write($brand, 'Can you come at seven?');
        $write($brand, 'We have a table by the window.');

        $this->travel(59)->minutes();
        $this->artisan('messages:email-unread')->assertSuccessful();
        Mail::assertNotSent(UnreadMessagesMail::class);

        $this->travel(2)->minutes();
        $this->artisan('messages:email-unread');
        Mail::assertSent(UnreadMessagesMail::class, function (UnreadMessagesMail $mail) use ($creator, $c) {
            $html = $mail->render();
            $this->assertStringContainsString('We have a table by the window.', $html);
            $this->assertStringContainsString("/inbox/{$c->code}", $html);

            return $mail->hasTo($creator->email) && $mail->hasSubject($c->brand->business_name.' sent you 2 messages');
        });

        // Nothing more until they have read them, however many follow.
        $write($brand, 'Or at eight?');
        $this->travel(3)->hours();
        $this->artisan('messages:email-unread');
        Mail::assertSent(UnreadMessagesMail::class, 1);

        // Read and answered: now the brand has one waiting, and later the creator again.
        Sanctum::actingAs($creator);
        $this->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk();
        $write($creator, 'Eight is perfect.');
        $this->travel(61)->minutes();
        $this->artisan('messages:email-unread');
        Mail::assertSent(UnreadMessagesMail::class, 2);
        Mail::assertSent(UnreadMessagesMail::class, fn (UnreadMessagesMail $mail) => $mail->hasTo($brand->email) && $mail->conversations[0]['count'] === 1);

        Sanctum::actingAs($brand);
        $this->getJson("/api/v1/collaborations/{$c->code}/thread")->assertOk();
        $write($brand, 'See you then.');
        NoticeKind::save($creator, ['messages' => ['email' => false]]);
        $this->travel(61)->minutes();
        $this->artisan('messages:email-unread');
        Mail::assertSent(UnreadMessagesMail::class, 2);
        $this->assertSame(0, DB::table('collab_messages')->where('created_at', '>', now())->count());
    }
}
