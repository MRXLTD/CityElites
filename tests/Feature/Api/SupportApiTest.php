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
        config(['app.support_email' => 'help@club.test']);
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
        Mail::assertSent(SupportTicketMail::class, fn ($m) => $m->hasTo('help@club.test') && $m->first);

        $ticket = SupportTicket::query()->sole();
        $photo = $ticket->messages()->first();
        $this->get("/api/v1/support/messages/{$photo->id}/attachment")->assertOk();

        // The team answers in the admin: the member is notified and emailed.
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.support.index'))->assertOk()->assertSee($code)->assertSee('Waiting for us');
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
