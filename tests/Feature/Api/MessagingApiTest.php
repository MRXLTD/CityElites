<?php

namespace Tests\Feature\Api;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\CollabMessage;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class MessagingApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private BrandProfile $brand;

    private InfluencerProfile $creator;

    private Offer $offer;

    private Collaboration $collab;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->brand = $this->makeBrand();
        $this->offer = $this->makeOffer($this->brand);
        $this->creator = $this->makeInfluencer();
        $slot = OfferSlot::query()->create(['offer_id' => $this->offer->id, 'starts_at' => now()->addDays(3), 'capacity' => 2, 'party_size_max' => 2]);
        $this->collab = app(CollaborationMachine::class)->request($this->creator, $this->offer, $slot, null, 1, null);
    }

    private function as(object $profile): static
    {
        Sanctum::actingAs($profile->user);

        return $this;
    }

    private function confirm(): void
    {
        app(CollaborationMachine::class)->accept($this->collab->fresh(), $this->brand->user);
    }

    public function test_older_messages_come_in_pages_when_scrolling_up(): void
    {
        $this->confirm();
        foreach (range(1, 120) as $n) {
            CollabMessage::query()->create(['collaboration_id' => $this->collab->id, 'sender_user_id' => $this->brand->user_id, 'body' => "Message $n"]);
        }
        $url = "/api/v1/collaborations/{$this->collab->code}/thread";

        $first = $this->as($this->creator)->getJson($url)->assertOk()->assertJsonCount(50, 'messages')->assertJsonPath('has_older', true);
        $this->assertSame('Message 71', $first->json('messages.0.body'));
        $second = $this->getJson($url.'/older?before='.$first->json('messages.0.id'))->assertOk()->assertJsonCount(50, 'messages')->assertJsonPath('has_older', true);
        $this->assertSame(['Message 21', 'Message 70'], [$second->json('messages.0.body'), $second->json('messages.49.body')]);
        $this->getJson($url.'/older?before='.$second->json('messages.0.id'))->assertJsonCount(20, 'messages')->assertJsonPath('has_older', false);
        $this->getJson($url.'/older')->assertStatus(422);

        // Nobody else's conversation.
        $this->as($this->makeInfluencer())->getJson($url.'/older?before=999999')->assertStatus(404);
    }

    /** Whatever happens is in the Inbox at once, before anybody has written (user decision 2026-12-31). */
    public function test_every_request_and_booking_has_its_conversation_from_the_start(): void
    {
        $says = function (?string $event, ?string $message, string $group): void {
            foreach ([$this->creator, $this->brand] as $side) {
                $this->as($side)->getJson('/api/v1/inbox')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $this->collab->code)
                    ->assertJsonPath('data.0.last_event', $event)->assertJsonPath('data.0.last_message', $message)->assertJsonPath('data.0.group', $group)->assertJsonPath('data.0.recent', true);
            }
        };
        $says('requested', null, 'requests');
        $this->travel(1)->minutes();
        $this->confirm();
        $says('confirmed', null, 'upcoming');
        $this->travel(1)->minutes();
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'Hello'])->assertSuccessful();
        $says(null, 'Hello', 'upcoming');
        $this->travel(1)->minutes();
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/cancel")->assertOk();
        $says('cancelled', null, 'past');

        // What is over leaves the list a week later.
        $this->travel(8)->days();
        $this->as($this->creator)->getJson('/api/v1/inbox')->assertJsonPath('data.0.recent', false);
    }

    public function test_before_a_decision_nobody_writes_until_the_brand_starts_the_conversation(): void
    {
        $url = "/api/v1/collaborations/{$this->collab->code}/messages";
        $start = "/api/v1/collaborations/{$this->collab->code}/conversation";

        $this->as($this->creator)->postJson($url, ['body' => 'Hi, excited!'])->assertStatus(409)->assertJsonPath('error.code', 'not_started');
        $this->as($this->brand)->postJson($url, ['body' => 'Welcome'])->assertStatus(409)->assertJsonPath('error.code', 'not_started_brand');
        $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}")
            ->assertJsonPath('available_actions', fn ($a) => in_array('start_conversation', $a, true));

        // Only the brand starts it.
        $this->as($this->creator)->postJson($start)->assertStatus(403);
        $this->as($this->brand)->postJson($start)->assertOk()
            ->assertJsonPath('available_actions', fn ($a) => ! in_array('start_conversation', $a, true));
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->creator->user->id, 'type' => 'v2_conversation_opened']);

        foreach (['a', 'b'] as $b) {
            $this->as($this->creator)->postJson($url, ['body' => $b])->assertCreated();
            $this->as($this->brand)->postJson($url, ['body' => $b])->assertCreated();
        }
    }

    public function test_accepting_opens_the_conversation(): void
    {
        $this->confirm();
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'Hi'])->assertCreated();
        $this->as($this->brand)->postJson("/api/v1/collaborations/{$this->collab->code}/conversation")->assertStatus(422);
    }

    public function test_after_confirmation_chat_is_open_and_after_decline_it_is_closed(): void
    {
        $this->confirm();
        $url = "/api/v1/collaborations/{$this->collab->code}/messages";
        foreach (['a', 'b', 'c'] as $b) {
            $this->as($this->creator)->postJson($url, ['body' => $b])->assertCreated();
        }

        app(CollaborationMachine::class)->cancel($this->collab->fresh(), $this->brand->user, null);
        $this->as($this->creator)->postJson($url, ['body' => 'd'])->assertStatus(409)->assertJsonPath('error.code', 'closed');
        $this->as($this->creator)->getJson("/api/v1/collaborations/{$this->collab->code}/thread")->assertOk()->assertJsonPath('can_send', false)->assertJsonCount(3, 'messages');
    }

    public function test_outsiders_cannot_read_or_write(): void
    {
        $other = $this->makeInfluencer();
        $this->as($other)->getJson("/api/v1/collaborations/{$this->collab->code}/thread")->assertNotFound();
        $this->as($other)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'x'])->assertNotFound();
        $m = CollabMessage::query()->create(['collaboration_id' => $this->collab->id, 'sender_user_id' => $this->creator->user_id, 'body' => 'x']);
        $this->as($other)->patchJson("/api/v1/messages/{$m->id}", ['body' => 'y'])->assertNotFound();
        $this->as($other)->getJson("/api/v1/messages/{$m->id}/attachment")->assertNotFound();
    }

    public function test_unread_counts_badges_and_reading_clears_them(): void
    {
        $this->confirm();
        $url = "/api/v1/collaborations/{$this->collab->code}/messages";
        $this->as($this->creator)->postJson($url, ['body' => 'one'])->assertCreated();
        $this->as($this->creator)->postJson($url, ['body' => 'two'])->assertCreated();

        $this->as($this->brand)->getJson('/api/v1/inbox/summary')->assertOk()->assertJsonPath('messages', 2);
        $this->as($this->brand)->getJson('/api/v1/inbox')->assertOk()->assertJsonPath('data.0.unread', 2)->assertJsonPath('data.0.last_message', 'two');
        $this->as($this->creator)->getJson('/api/v1/inbox/summary')->assertJsonPath('messages', 0);

        // The other party's username lets the thread bar open their profile.
        $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread")->assertOk()
            ->assertJsonPath('other.username', $this->collab->influencer->user->username)
            // Its first notice shows the invitation.
            ->assertJsonPath('invitation.title', $this->collab->offer->displayName())
            ->assertJsonPath('invitation.starts_at', $this->collab->slot->starts_at->toIso8601String())
            ->assertJsonPath('invitation.by_brand', false)
            ->assertJsonPath('events.0.type', 'requested');
        // Reading the thread clears the messages; the badge adds what is left under Updates.
        $left = $this->as($this->brand)->getJson('/api/v1/inbox/summary')->assertJsonPath('messages', 0)->json();
        $this->assertSame($left['updates'], $left['unread']);
        $this->as($this->brand)->postJson('/api/v1/notifications/read')->assertOk();
        $this->as($this->brand)->getJson('/api/v1/inbox/summary')->assertJsonPath('unread', 0);
    }

    public function test_polling_returns_only_new_edited_and_removed(): void
    {
        $this->confirm();
        $url = "/api/v1/collaborations/{$this->collab->code}/messages";
        $first = $this->as($this->creator)->postJson($url, ['body' => 'first'])->json('id');

        $snap = $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread")->assertOk()->json();
        $this->assertSame([$first], collect($snap['messages'])->pluck('id')->all());

        $second = $this->as($this->creator)->postJson($url, ['body' => 'second'])->json('id');
        $this->travel(2)->seconds();
        $this->as($this->creator)->patchJson("/api/v1/messages/{$first}", ['body' => 'first (edited)'])->assertOk();
        $this->travel(2)->seconds();

        $poll = $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread?after={$first}&since=".urlencode($snap['marker']))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$first, $second], collect($poll['messages'])->pluck('id')->all());

        $this->as($this->creator)->deleteJson("/api/v1/messages/{$second}")->assertOk();
        $poll2 = $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread?after={$second}&since=".urlencode($poll['marker']))->json();
        $this->assertSame([$second], $poll2['removed_ids']);
    }

    public function test_only_the_author_can_change_a_message_and_only_for_fifteen_minutes(): void
    {
        $this->confirm();
        $id = $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'hi'])->json('id');

        $this->as($this->brand)->patchJson("/api/v1/messages/{$id}", ['body' => 'hacked'])->assertForbidden();
        $this->travel(16)->minutes();
        $this->as($this->creator)->patchJson("/api/v1/messages/{$id}", ['body' => 'late'])->assertStatus(409)->assertJsonPath('error.code', 'edit_window');
        $this->as($this->creator)->deleteJson("/api/v1/messages/{$id}")->assertStatus(409);
    }

    public function test_photos_are_stored_privately_and_served_to_parties_only(): void
    {
        $this->confirm();
        $res = $this->as($this->creator)->post("/api/v1/collaborations/{$this->collab->code}/messages", ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)], ['Accept' => 'application/json'])->assertCreated();
        $id = $res->json('id');
        $this->assertNotNull($res->json('photo_url'));

        $this->as($this->brand)->get("/api/v1/messages/{$id}/attachment")->assertOk();
        $this->as($this->makeBrand())->get("/api/v1/messages/{$id}/attachment")->assertNotFound();
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", [])->assertStatus(422);

        $this->as($this->creator)->post("/api/v1/collaborations/{$this->collab->code}/messages", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_a_message_notifies_the_other_party(): void
    {
        $this->confirm();
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'Hello there'])->assertCreated();

        $n = AppNotification::query()->where('user_id', $this->brand->user_id)->where('type', 'message')->first();
        $this->assertNotNull($n);
        $this->assertSame('Hello there', $n->body);
        $this->assertSame("/inbox/{$this->collab->code}", $n->url);
    }

    public function test_long_poll_returns_promptly_when_nothing_changes_and_wait_is_zero(): void
    {
        $this->confirm();
        $id = $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'x'])->json('id');
        $t = microtime(true);
        $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread?after={$id}&wait=0")->assertOk()->assertJsonCount(0, 'messages');
        $this->assertLessThan(2, microtime(true) - $t);
    }

    public function test_what_changed_between_two_polls_arrives_at_once_even_within_the_same_second(): void
    {
        $this->confirm();
        $thread = "/api/v1/collaborations/{$this->collab->code}/thread";
        $id = $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'A mistake'])->json('id');
        $marker = $this->as($this->brand)->getJson("{$thread}?after=0")->assertJsonCount(1, 'messages')->json('marker');

        usleep(2_000);
        $this->as($this->creator)->deleteJson("/api/v1/messages/{$id}")->assertOk();

        $t = microtime(true);
        $next = $this->as($this->brand)->getJson("{$thread}?after={$id}&since=".rawurlencode($marker).'&wait=5')->assertOk()->assertJsonPath('removed_ids', [$id]);
        $this->assertLessThan(2, microtime(true) - $t, 'the held poll sees what came before it');
        $this->assertGreaterThan($marker, $next->json('marker'));

        // Nothing new after that, and a marker that is none is no error.
        $this->as($this->brand)->getJson("{$thread}?after={$id}&since=".rawurlencode($next->json('marker')))->assertJsonPath('removed_ids', [])->assertJsonPath('marker', $next->json('marker'));
        $this->as($this->brand)->getJson("{$thread}?after={$id}&since=yesterday")->assertOk()->assertJsonPath('removed_ids', []);
    }

    public function test_an_open_conversation_asks_briefly_and_hears_of_every_change(): void
    {
        $this->confirm();
        $thread = "/api/v1/collaborations/{$this->collab->code}/thread";
        $id = $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'Hello'])->json('id');
        $ask = fn ($who, string $version) => $this->as($who)->getJson("{$thread}?after={$id}&version={$version}&wait=20")->assertOk();

        // Reading it changes nothing for the reader, and tells the other side "Seen".
        $mine = $this->as($this->creator)->getJson("{$thread}?after=0")->json('version');
        $ask($this->creator, $mine)->assertExactJson(['unchanged' => true]);
        $theirs = $this->as($this->brand)->getJson("{$thread}?after=0")->json('version');
        $t = microtime(true);
        $ask($this->brand, $theirs)->assertExactJson(['unchanged' => true]);
        $this->assertLessThan(2, microtime(true) - $t, 'a version never waits');
        $mine = $ask($this->creator, $mine)->assertJsonPath('other_read_up_to', $id)->json('version');
        $ask($this->creator, $mine)->assertExactJson(['unchanged' => true]);

        // A message taken back, and a booking that is cancelled.
        $this->as($this->creator)->deleteJson("/api/v1/messages/{$id}")->assertOk();
        $theirs = $ask($this->brand, $theirs)->assertJsonMissingPath('unchanged')->json('version');
        $ask($this->brand, $theirs)->assertExactJson(['unchanged' => true]);
        $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/cancel", ['reason' => 'Ill'])->assertOk();
        $ask($this->brand, $theirs)->assertJsonPath('status', 'cancelled')->assertJsonPath('can_send', false);
    }

    public function test_admin_sees_and_removes_messages(): void
    {
        $this->confirm();
        $id = $this->as($this->creator)->postJson("/api/v1/collaborations/{$this->collab->code}/messages", ['body' => 'secret words'])->json('id');
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.collaborations.show', $this->collab))->assertOk()->assertSee('secret words');
        $this->actingAs($admin)->delete(route('admin.collab-messages.remove', $id))->assertRedirect();
        $this->actingAs($admin)->get(route('admin.collaborations.show', $this->collab))->assertDontSee('secret words')->assertSee('Removed by admin');

        $this->as($this->brand)->getJson("/api/v1/collaborations/{$this->collab->code}/thread?after=0")->assertJsonCount(0, 'messages');
    }
}
