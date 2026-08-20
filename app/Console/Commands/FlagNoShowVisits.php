<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\Visit;
use Illuminate\Console\Command;

/**
 * Every 'scheduled' visit whose date has genuinely passed (the scheduled
 * day itself still counts as completable — see Visit::isVisitDateReached()'s
 * own date-string-comparison reasoning, mirrored here as "strictly before
 * today") without ever being completed becomes 'no_show'. Deliberately
 * does NOT reject the underlying Application the way VisitController::
 * cancel() does — a no-show is "didn't happen", not "this collaboration
 * is off"; VisitController::propose() explicitly still allows re-proposing
 * from 'no_show' so the two parties can reschedule.
 *
 * Party-agnostic by design: completion requires BOTH an influencer-
 * generated QR/PIN and a brand scan, so an unscanned visit doesn't prove
 * which side (if either) is actually at fault — see Message::
 * eventTitleFor()'s 'visit_no_show' arm for how that's reflected in the
 * chat card's wording. No score penalty this round, by deliberate,
 * narrower scope decision — see CLAUDE.md.
 */
class FlagNoShowVisits extends Command
{
    protected $signature = 'visits:flag-no-shows';

    protected $description = 'Mark scheduled visits whose date has passed without being completed as no-shows.';

    public function handle(): int
    {
        $today = now()->toDateString();

        $visits = Visit::where('status', 'scheduled')
            ->whereDate('scheduled_date', '<', $today)
            ->with('application.campaign.brandProfile.user', 'application.influencerProfile.user')
            ->get();

        foreach ($visits as $visit) {
            $application = $visit->application;
            $brandUser = $application->campaign->brandProfile?->user;
            $influencerUser = $application->influencerProfile?->user;

            if (! $brandUser || ! $influencerUser) {
                continue;
            }

            $visit->update(['status' => 'no_show']);

            $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
            $conversation = Conversation::findOrCreateForApplication($application);

            // No real human actor for a scheduled-command event — the
            // brand's own user id is a technical placeholder only;
            // Message::eventTitleFor()'s 'visit_no_show' arm returns a
            // fixed neutral string regardless of sender, so this never
            // actually reads as "the brand did something".
            $conversation->logEvent('visit_no_show', $subtitle, $brandUser->id, null, $visit->id);

            AppNotification::send(
                recipient: $influencerUser,
                type: 'visit_no_show',
                title: $application->campaign->brandProfile?->business_name ?? 'Visit missed',
                body: 'Visit marked as a no-show: '.$subtitle,
                url: route('chats.show', $conversation->id, absolute: false),
                imageUrl: $application->campaign->brandProfile?->profileImageUrl()
            );

            AppNotification::send(
                recipient: $brandUser,
                type: 'visit_no_show',
                title: $application->influencerProfile?->known_as ?: $influencerUser->name,
                body: 'Visit marked as a no-show: '.$subtitle,
                url: route('chats.show', $conversation->id, absolute: false),
                imageUrl: $application->influencerProfile?->profileImageUrl()
            );
        }

        $this->info("Flagged {$visits->count()} visit(s) as no-shows.");

        return self::SUCCESS;
    }
}
