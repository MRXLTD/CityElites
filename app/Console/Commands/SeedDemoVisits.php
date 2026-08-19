<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Models\Visit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * One-off demo-data helper, not a re-runnable seeder (same "one-off data
 * setup" convention as the existing admin-bootstrap command) — assigns
 * every currently-accepted Application with no Visit yet a randomized,
 * realistic visit state (none/proposed/scheduled/completed, with varied
 * one-sided/mutual/no-rating combinations on the completed ones), purely
 * so the new visit-scheduling/QR-PIN-completion UI has real variety to
 * look at on this project's demo data. Explicit permission granted to
 * randomize existing demo data — see CLAUDE.md/project memory for context.
 * Safe to run more than once: only touches applications with no Visit row
 * yet, so a second run just picks up anything newly accepted since.
 */
class SeedDemoVisits extends Command
{
    protected $signature = 'demo:seed-visits';

    protected $description = 'Assign randomized Visit states to accepted applications that have none yet, for demo-data variety.';

    public function handle(): int
    {
        $applications = Application::where('status', 'accepted')
            ->whereDoesntHave('visit')
            ->with('campaign.brandProfile.user', 'influencerProfile.user')
            ->get();

        if ($applications->isEmpty()) {
            $this->info('No accepted applications without a Visit — nothing to do.');

            return self::SUCCESS;
        }

        $counts = ['none' => 0, 'proposed' => 0, 'scheduled' => 0, 'completed' => 0];

        foreach ($applications as $application) {
            $brandUser = $application->campaign->brandProfile->user;
            $influencerUser = $application->influencerProfile->user;

            if (! $brandUser || ! $influencerUser) {
                continue;
            }

            $roll = random_int(1, 100);

            if ($roll <= 30) {
                $counts['none']++;

                continue;
            }

            if ($roll <= 50) {
                $this->seedProposed($application, $brandUser->id);
                $counts['proposed']++;

                continue;
            }

            if ($roll <= 70) {
                $this->seedScheduled($application);
                $counts['scheduled']++;

                continue;
            }

            $this->seedCompleted($application, $brandUser->id);
            $counts['completed']++;
        }

        $this->info('Seeded visit states: '.collect($counts)->map(fn ($count, $label) => "{$label}={$count}")->implode(', '));

        return self::SUCCESS;
    }

    private function seedProposed(Application $application, int $brandUserId): void
    {
        $date = now()->addDays(random_int(3, 21))->toDateString();

        Visit::create([
            'application_id' => $application->id,
            'status' => 'proposed',
            'proposed_date' => $date,
            'proposed_by_user_id' => $brandUserId,
            'proposed_at' => now()->subDays(random_int(0, 3)),
        ]);
    }

    private function seedScheduled(Application $application): void
    {
        $date = now()->addDays(random_int(1, 30))->toDateString();

        Visit::create([
            'application_id' => $application->id,
            'status' => 'scheduled',
            'scheduled_date' => $date,
            'scheduled_at' => now()->subDays(random_int(1, 5)),
        ]);
    }

    private function seedCompleted(Application $application, int $brandUserId): void
    {
        $visitDate = now()->subDays(random_int(2, 60))->toDateString();

        // Roughly 40% both rated, 30% only the brand has, 15% only the
        // influencer has, 15% neither yet — plausible variety for the
        // blind-until-mutual rating UI.
        $ratingRoll = random_int(1, 100);
        $brandRated = $ratingRoll <= 70;
        $influencerRated = $ratingRoll <= 40 || ($ratingRoll > 85);

        Visit::create([
            'application_id' => $application->id,
            'status' => 'completed',
            'scheduled_date' => $visitDate,
            'scheduled_at' => now()->subDays(random_int(61, 65)),
            'completed_at' => now()->subDays(random_int(2, 60)),
            'completed_by_user_id' => $brandUserId,
            'brand_rated_influencer' => $brandRated ? (bool) random_int(0, 1) : null,
            'brand_rated_influencer_at' => $brandRated ? now()->subDays(random_int(1, 55)) : null,
            'influencer_rated_brand' => $influencerRated ? (bool) random_int(0, 1) : null,
            'influencer_rated_brand_at' => $influencerRated ? now()->subDays(random_int(1, 55)) : null,
            'qr_token' => Str::random(48),
            'pin_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'code_expires_at' => now()->subDays(random_int(2, 60)),
        ]);
    }
}
