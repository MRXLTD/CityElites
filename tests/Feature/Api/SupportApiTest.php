<?php

namespace Tests\Feature\Api;

use App\Domain\SupportDesk\SupportTicket;
use App\Mail\SupportReplyMail;
use App\Mail\SupportTicketMail;
use App\Mail\SupportTicketReplyMail;
use App\Models\AppNotification;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Me → Support: each request is a conversation with the team; closed ones are read-only for good. */
class SupportApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_member_opens_a_request_and_the_team_answers_in_it(): void
    {
        Mail::fake();
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $creator = $this->makeInfluencer();

        $this->postJson('/api/v1/support/tickets', ['body' => 'My card will not open.'])->assertUnauthorized();
        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/support/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/support/tickets', ['body' => 'Short'])->assertStatus(422);

        $code = $this->post('/api/v1/support/tickets', [
            'body' => "My card will not open\nIt spins and then nothing.",
            'photo' => UploadedFile::fake()->image('screen.png', 300, 600),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('subject', 'My card will not open')
            ->assertJsonPath('open', true)
            ->assertJsonPath('messages.0.mine', true)
            ->json('code');
        $this->assertMatchesRegularExpression('/^T[A-Z]{4}$/', $code);
        Mail::assertSent(SupportTicketMail::class, fn ($m) => $m->hasTo($admin->email) && $m->first);

        $ticket = SupportTicket::query()->sole();
        $photo = $ticket->messages()->first();
        $this->get("/api/v1/support/messages/{$photo->id}/attachment")->assertOk();

        // The team answers in the admin: the member is notified and emailed.
        $this->actingAs($admin)->get(route('admin.inbox.index'))->assertOk()->assertSee($code)->assertSee('Waiting for us');
        $this->actingAs($admin)->get(route('admin.support.show', $ticket))->assertOk()->assertSee('It spins and then nothing.');
        $this->actingAs($admin)->post(route('admin.support.reply', $ticket), ['body' => 'Try updating the app, then open it again.'])->assertSessionHas('admin_success');
        Mail::assertSent(SupportTicketReplyMail::class, fn ($m) => $m->hasTo($creator->user->email) && str_contains($m->render(), 'Try updating the app') && str_contains($m->render(), '/me/support/'.$code));
        $this->assertTrue(AppNotification::query()->where('user_id', $creator->user->id)->where('type', 'support_reply')->where('url', '/me/support/'.$code)->exists());

        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/support/tickets')->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.last_from_support', true);
        $this->getJson("/api/v1/support/tickets/{$code}")
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.1.staff', true)
            ->assertJsonPath('messages.1.mine', false);
        $this->getJson('/api/v1/support/tickets')->assertJsonPath('data.0.unread', 0);
        $last = $ticket->messages()->max('id');
        $this->getJson("/api/v1/support/tickets/{$code}?after={$last}")->assertJsonCount(0, 'messages');

        $this->postJson("/api/v1/support/tickets/{$code}/messages", ['body' => 'That worked, thank you!'])->assertCreated()->assertJsonPath('mine', true);
        Mail::assertSent(SupportTicketMail::class, fn ($m) => ! $m->first);

        // The member closes it: readable, never answered or reopened again, by either side.
        $this->postJson("/api/v1/support/tickets/{$code}/close")->assertOk()->assertJsonPath('open', false)->assertJsonPath('closed_by', 'you');
        $this->postJson("/api/v1/support/tickets/{$code}/messages", ['body' => 'One more thing'])->assertStatus(409)->assertJsonPath('error.code', 'ticket_closed');
        $this->getJson("/api/v1/support/tickets/{$code}")->assertOk()->assertJsonCount(3, 'messages');
        $this->actingAs($admin)->post(route('admin.support.reply', $ticket), ['body' => 'Anything else?'])->assertSessionHas('admin_error');
        $this->assertSame(3, $ticket->messages()->count());
    }

    public function test_the_team_closes_a_request_and_others_cannot_see_it(): void
    {
        Mail::fake();
        $creator = $this->makeInfluencer();
        $other = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);
        $code = $this->postJson('/api/v1/support/tickets', ['body' => 'How do I change my city?'])->json('code');

        Sanctum::actingAs($other->user);
        $this->getJson("/api/v1/support/tickets/{$code}")->assertNotFound();
        $this->postJson("/api/v1/support/tickets/{$code}/messages", ['body' => 'Hello there'])->assertNotFound();
        $this->getJson('/api/v1/support/tickets')->assertJsonCount(0, 'data');

        $admin = $this->makeUser('admin');
        $ticket = SupportTicket::query()->sole();
        $this->actingAs($admin)->post(route('admin.support.reply', $ticket), ['body' => 'Account → Cities.', 'close' => '1'])->assertSessionHas('admin_success');
        $this->assertTrue(AppNotification::query()->where('user_id', $creator->user->id)->where('type', 'support_closed')->exists());

        Sanctum::actingAs($creator->user);
        $this->getJson("/api/v1/support/tickets/{$code}")->assertJsonPath('open', false)->assertJsonPath('closed_by', 'support')->assertJsonCount(2, 'messages');
        $this->postJson("/api/v1/support/tickets/{$code}/messages", ['body' => 'Thanks'])->assertStatus(409);
    }

    public function test_a_request_says_what_it_is_about(): void
    {
        Mail::fake();
        $creator = $this->makeInfluencer()->user;
        Sanctum::actingAs($creator);
        $topics = array_column($this->getJson('/api/v1/support/tickets')->assertOk()->json('topics'), 'label', 'key');
        $this->assertSame('Card and status', $topics['card']);
        $this->assertArrayNotHasKey('plan', $topics);
        $this->postJson('/api/v1/support/tickets', ['body' => 'We would like to pay.', 'topic' => 'plan'])->assertStatus(422);
        $code = $this->postJson('/api/v1/support/tickets', ['body' => 'My card will not open.', 'topic' => 'card'])->assertCreated()->assertJsonPath('topic', 'Card and status')->json('code');
        $this->getJson('/api/v1/support/tickets')->assertJsonPath('data.0.topic', 'Card and status');
        $this->postJson('/api/v1/support/tickets', ['body' => 'From an older app.'])->assertCreated()->assertJsonPath('topic', null);

        Sanctum::actingAs($this->makeBrand()->user);
        $this->assertContains('plan', array_column($this->getJson('/api/v1/support/tickets')->json('topics'), 'key'));

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.inbox.index', ['filter' => 'all', 'topic' => 'card']))->assertOk()->assertSee('My card will not open.')->assertDontSee('From an older app.');
        $this->actingAs($admin)->get(route('admin.support.show', $code))->assertOk()->assertSee('Card and status');
    }

    public function test_an_answer_marks_support_and_nothing_else(): void
    {
        Mail::fake();
        $creator = $this->makeInfluencer();
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($creator->user);
        $code = $this->postJson('/api/v1/support/tickets', ['body' => 'My card will not open.'])->json('code');
        $this->getJson('/api/v1/inbox')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->post(route('admin.support.reply', SupportTicket::query()->sole()), ['body' => 'Try updating the app.'])->assertSessionHas('admin_success');

        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/inbox/summary')->assertJson(['unread' => 1, 'messages' => 0, 'updates' => 0, 'support' => 1]);
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/support/tickets')->assertJsonPath('data.0.unread', 1);
        $this->getJson("/api/v1/support/tickets/{$code}")->assertOk();
        $this->getJson('/api/v1/inbox/summary')->assertJson(['unread' => 0, 'support' => 0]);

        // When it is closed, that is an update that leads there.
        $this->actingAs($admin)->post(route('admin.support.close', SupportTicket::query()->sole()));
        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.url', '/me/support/'.$code);
        $this->getJson('/api/v1/notifications', ['X-App-Version' => '0.18.1 (218)'])->assertJsonPath('data.0.url', '/inbox/'.$code);
    }

    /** iPhone builds of 0.18. */
    public function test_requests_stood_in_the_inbox_beside_the_other_conversations(): void
    {
        Mail::fake();
        $creator = $this->makeInfluencer();
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($creator->user);
        $this->withHeader('X-App-Version', '0.18.1 (218)');
        $code = $this->postJson('/api/v1/support/tickets', ['body' => 'My card will not open.'])->json('code');
        $this->getJson('/api/v1/inbox')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'support')->assertJsonPath('data.0.code', $code)->assertJsonPath('data.0.collaboration_id', null)
            ->assertJsonPath('data.0.other.name', 'Member Support')->assertJsonPath('data.0.title', 'My card will not open.')->assertJsonPath('data.0.unread', 0);

        $this->actingAs($admin)->post(route('admin.support.reply', SupportTicket::query()->sole()), ['body' => 'Try updating the app.'])->assertSessionHas('admin_success');
        // An unread message, not an update as well.
        Sanctum::actingAs($creator->user);
        $this->getJson('/api/v1/inbox')->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.last_message', 'Try updating the app.');
        $this->getJson('/api/v1/inbox/summary')->assertJson(['unread' => 1, 'messages' => 1, 'updates' => 0]);
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
        // Builds from before that keep the page they have.
        $old = ['X-App-Version' => '0.17.2 (202)'];
        $this->getJson('/api/v1/inbox', $old)->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/inbox/summary', $old)->assertJson(['messages' => 0, 'updates' => 1]);
        $this->getJson('/api/v1/notifications', $old)->assertJsonPath('data.0.url', '/me/support/'.$code);

        $this->getJson("/api/v1/support/tickets/{$code}")->assertOk();
        $this->getJson('/api/v1/inbox/summary')->assertJson(['unread' => 0]);
        // Nobody else sees any of it.
        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->getJson('/api/v1/inbox')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/inbox/summary')->assertJson(['unread' => 0]);
    }

    public function test_older_apps_still_open_a_request(): void
    {
        Mail::fake();
        $creator = $this->makeInfluencer();
        Sanctum::actingAs($creator->user);
        $this->postJson('/api/v1/support', ['message' => 'My card will not open on my phone.'])->assertCreated();
        $this->assertSame('My card will not open on my phone.', SupportTicket::query()->sole()->subject);
    }

    public function test_contact_messages_are_still_answered_by_email(): void
    {
        Mail::fake();
        config(['app.support_email' => 'help@club.test']);
        $m = ContactMessage::query()->create(['name' => 'Ana', 'email' => 'ana@example.test', 'topic' => 'creator', 'message' => 'How do I join the club?']);
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(route('admin.contact.reply', $m), ['reply' => 'Request membership on the site.'])->assertSessionHas('admin_success');
        Mail::assertSent(SupportReplyMail::class, fn ($mail) => $mail->hasTo('ana@example.test') && $mail->hasFrom('help@club.test'));
    }
}
