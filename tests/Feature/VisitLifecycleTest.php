<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class VisitLifecycleTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function scheduledVisit(string $date): array
    {
        $brand = $this->makeBrand();
        $influencer = $this->makeInfluencer();
        $offer = $this->makeOffer($brand);
        $application = $this->makeApplication($offer, $influencer, ['status' => 'accepted']);

        $visit = Visit::forceCreate([
            'application_id' => $application->id,
            'status' => 'scheduled',
            'scheduled_date' => $date,
            'scheduled_at' => now(),
        ]);

        return [$visit, $application, $brand->user, $influencer->user];
    }

    public function test_propose_accept_happy_path(): void
    {
        $brand = $this->makeBrand();
        $influencer = $this->makeInfluencer();
        $application = $this->makeApplication($this->makeOffer($brand), $influencer, ['status' => 'accepted']);
        $date = now()->addDays(3)->toDateString();

        $this->actingAs($brand->user)
            ->postJson(route('visits.propose', $application), ['date' => $date])
            ->assertOk();

        $visit = $application->visit()->first();
        $this->assertSame('proposed', $visit->status);

        // The proposer can't confirm their own date.
        $this->actingAs($brand->user)->postJson(route('visits.accept', $visit))->assertStatus(422);

        $this->actingAs($influencer->user)->postJson(route('visits.accept', $visit))->assertOk();
        $this->assertSame('scheduled', $visit->fresh()->status);
        $this->assertSame($date, $visit->fresh()->scheduled_date->toDateString());
    }

    public function test_propose_rejects_past_date_and_completed_visit(): void
    {
        [$visit, $application, $brandUser] = $this->scheduledVisit(now()->addDays(2)->toDateString());

        $this->actingAs($brandUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->subDay()->toDateString()])
            ->assertStatus(422);

        $visit->update(['status' => 'completed', 'completed_at' => now()]);

        $this->actingAs($brandUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(5)->toDateString()])
            ->assertStatus(422);
    }

    public function test_reschedule_request_then_decline_restores_original_date(): void
    {
        $original = now()->addDays(2)->toDateString();
        [$visit, $application, $brandUser, $influencerUser] = $this->scheduledVisit($original);

        $this->actingAs($influencerUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(6)->toDateString()])
            ->assertOk();

        $visit->refresh();
        $this->assertSame('proposed', $visit->status);
        $this->assertSame($original, $visit->previous_scheduled_date->toDateString());
        $this->assertTrue(AppNotification::where('user_id', $brandUser->id)->where('type', 'visit_reschedule_requested')->exists());

        // The requester can't decline their own request.
        $this->actingAs($influencerUser)->postJson(route('visits.decline-reschedule', $visit))->assertStatus(422);

        $this->actingAs($brandUser)->postJson(route('visits.decline-reschedule', $visit))->assertOk();

        $visit->refresh();
        $this->assertSame('scheduled', $visit->status);
        $this->assertSame($original, $visit->scheduled_date->toDateString());
        $this->assertNull($visit->previous_scheduled_date);
    }

    public function test_counter_proposal_during_reschedule_keeps_original_date_as_fallback(): void
    {
        $original = now()->addDays(2)->toDateString();
        [$visit, $application, $brandUser, $influencerUser] = $this->scheduledVisit($original);

        $this->actingAs($influencerUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(6)->toDateString()])
            ->assertOk();

        // Brand counters instead of accepting/declining.
        $this->actingAs($brandUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(8)->toDateString()])
            ->assertOk();

        $this->assertSame($original, $visit->fresh()->previous_scheduled_date?->toDateString());

        // So the influencer can still fall back to the agreed date.
        $this->actingAs($influencerUser)->postJson(route('visits.decline-reschedule', $visit))->assertOk();
        $this->assertSame($original, $visit->fresh()->scheduled_date->toDateString());
    }

    public function test_decline_reschedule_refuses_to_restore_a_date_that_has_passed(): void
    {
        [$visit, , $brandUser, $influencerUser] = $this->scheduledVisit(now()->addDays(2)->toDateString());

        $visit->update([
            'status' => 'proposed',
            'proposed_date' => now()->addDays(5)->toDateString(),
            'proposed_by_user_id' => $influencerUser->id,
            'previous_scheduled_date' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($brandUser)->postJson(route('visits.decline-reschedule', $visit))->assertStatus(422);
    }

    public function test_new_date_resets_reminder_state_so_the_new_date_gets_reminded(): void
    {
        [$visit, $application, $brandUser, $influencerUser] = $this->scheduledVisit(now()->addDay()->toDateString());

        $this->artisan('visits:send-reminders')->assertSuccessful();
        $this->assertNotNull($visit->fresh()->reminder_sent_at);

        // Reschedule to a date 1 day out again (simulating "tomorrow" on a later run).
        $this->actingAs($influencerUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(4)->toDateString()])
            ->assertOk();
        $this->actingAs($brandUser)->postJson(route('visits.accept', $visit))->assertOk();

        $this->assertNull($visit->fresh()->reminder_sent_at);
        $this->assertNull($visit->fresh()->qr_token);

        $this->travel(3)->days();
        $before = AppNotification::where('type', 'visit_reminder')->count();
        $this->artisan('visits:send-reminders')->assertSuccessful();
        $this->assertSame($before + 2, AppNotification::where('type', 'visit_reminder')->count());
    }

    public function test_reminders_are_idempotent_and_no_shows_are_flagged(): void
    {
        [$visit] = $this->scheduledVisit(now()->addDay()->toDateString());

        $this->artisan('visits:send-reminders');
        $this->artisan('visits:send-reminders');
        $this->assertSame(2, AppNotification::where('type', 'visit_reminder')->count());

        $this->travel(3)->days();
        $this->artisan('visits:flag-no-shows')->assertSuccessful();
        $this->assertSame('no_show', $visit->fresh()->status);
        $this->assertSame('accepted', $visit->application->fresh()->status);
    }

    public function test_pin_completion_is_rate_limited(): void
    {
        [$visit, , $brandUser] = $this->scheduledVisit(now()->toDateString());
        $visit->update(['pin_code' => '1234', 'qr_token' => 'tok', 'code_expires_at' => now()->addMinutes(10)]);

        foreach (range(1, 10) as $i) {
            $this->actingAs($brandUser)->postJson(route('visits.complete', $visit), ['pin' => '0000'])->assertStatus(422);
        }

        $this->actingAs($brandUser)->postJson(route('visits.complete', $visit), ['pin' => '1234'])->assertStatus(429);
    }

    public function test_cancel_rejects_application_and_locks_chat(): void
    {
        [$visit, $application, $brandUser, $influencerUser] = $this->scheduledVisit(now()->addDays(2)->toDateString());
        $conversation = $application->conversation()->first();

        $this->actingAs($influencerUser)->postJson(route('chats.messages.store', $conversation), ['body' => 'hi'])->assertOk();
        $this->actingAs($brandUser)->postJson(route('visits.cancel', $visit))->assertOk();

        $this->assertSame('rejected', $application->fresh()->status);
        $this->actingAs($influencerUser)->postJson(route('chats.messages.store', $conversation), ['body' => 'hello?'])->assertStatus(403);
    }

    public function test_five_wrong_pins_burn_the_code(): void
    {
        [$visit, , $brandUser] = $this->scheduledVisit(now()->toDateString());
        $visit->update(['pin_code' => '1234', 'qr_token' => 'tok', 'code_expires_at' => now()->addMinutes(10)]);

        foreach (range(1, 5) as $i) {
            $this->actingAs($brandUser)->postJson(route('visits.complete', $visit), ['pin' => '0000'])->assertStatus(422);
        }

        $this->assertNull($visit->fresh()->pin_code);
        // The right PIN no longer works — the influencer must mint a new code.
        $this->actingAs($brandUser)->postJson(route('visits.complete', $visit), ['pin' => '1234'])->assertStatus(422);
        $this->assertSame('scheduled', $visit->fresh()->status);
    }

    public function test_cancel_and_proposal_notify_the_other_party(): void
    {
        [$visit, $application, $brandUser, $influencerUser] = $this->scheduledVisit(now()->addDays(2)->toDateString());

        $visit->update(['status' => 'no_show']);
        $this->actingAs($brandUser)
            ->postJson(route('visits.propose', $application), ['date' => now()->addDays(4)->toDateString()])
            ->assertOk();
        $this->assertTrue(AppNotification::where('user_id', $influencerUser->id)->where('type', 'visit_proposed')->exists());

        $this->actingAs($influencerUser)->postJson(route('visits.cancel', $visit))->assertOk();
        $this->assertTrue(AppNotification::where('user_id', $brandUser->id)->where('type', 'visit_cancelled')->exists());
    }
}
