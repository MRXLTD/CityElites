<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\Visit;
use Illuminate\Console\Command;

/**
 * Two nudges for a scheduled visit, neither logged as a chat event card —
 * matches this app's existing precedent (VisitController::logVisitEvent())
 * that not every touch gets a permanent divider, only "the date is
 * confirmed" does. reminder_sent_at/ready_notified_at make each nudge
 * idempotent — safe to run this command more than once a day (e.g. after
 * a deploy) without re-notifying anyone.
 */
class SendVisitReminders extends Command
{
    protected $signature = 'visits:send-reminders';

    protected $description = 'Notify both parties the day before a scheduled visit, and the influencer again once it can be completed.';

    public function handle(): int
    {
        $dayBeforeCount = $this->sendDayBeforeReminders();
        $readyCount = $this->sendReadyNotifications();

        $this->info("Sent {$dayBeforeCount} day-before reminder(s) and {$readyCount} ready-to-complete notification(s).");

        return self::SUCCESS;
    }

    private function sendDayBeforeReminders(): int
    {
        $tomorrow = now()->addDay()->toDateString();

        $visits = Visit::where('status', 'scheduled')
            ->whereDate('scheduled_date', $tomorrow)
            ->whereNull('reminder_sent_at')
            ->with('application.campaign.brandProfile.user', 'application.influencerProfile.user')
            ->get();

        foreach ($visits as $visit) {
            $application = $visit->application;
            $brandUser = $application->campaign->brandProfile?->user;
            $influencerUser = $application->influencerProfile?->user;

            if (! $brandUser || ! $influencerUser) {
                continue;
            }

            $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
            $conversation = Conversation::findOrCreateForApplication($application);
            $conversationUrl = route('chats.show', $conversation->id, absolute: false);

            AppNotification::send(
                recipient: $influencerUser,
                type: 'visit_reminder',
                title: $application->campaign->brandProfile?->business_name ?? 'Visit reminder',
                body: 'Visit tomorrow: '.$subtitle,
                url: $conversationUrl,
                imageUrl: $application->campaign->brandProfile?->profileImageUrl()
            );

            AppNotification::send(
                recipient: $brandUser,
                type: 'visit_reminder',
                title: $application->influencerProfile?->known_as ?: $influencerUser->name,
                body: 'Visit tomorrow: '.$subtitle,
                url: $conversationUrl,
                imageUrl: $application->influencerProfile?->profileImageUrl()
            );

            $visit->update(['reminder_sent_at' => now()]);
        }

        return $visits->count();
    }

    private function sendReadyNotifications(): int
    {
        $visits = Visit::where('status', 'scheduled')
            ->whereDate('scheduled_date', '<=', now()->toDateString())
            ->whereNull('ready_notified_at')
            ->with('application.campaign.brandProfile', 'application.influencerProfile.user')
            ->get();

        $notified = 0;

        foreach ($visits as $visit) {
            $application = $visit->application;
            $influencerUser = $application->influencerProfile?->user;

            if (! $influencerUser || ! $visit->isVisitDateReached()) {
                continue;
            }

            $subtitle = $application->offer?->displayName() ?? $application->campaign->name;

            AppNotification::send(
                recipient: $influencerUser,
                type: 'visit_reminder',
                title: $application->campaign->brandProfile?->business_name ?? 'Visit ready',
                body: 'You can complete this visit now — open Offers to generate your QR code.',
                url: route('offers.index', absolute: false),
                imageUrl: $application->campaign->brandProfile?->profileImageUrl()
            );

            $visit->update(['ready_notified_at' => now()]);
            $notified++;
        }

        return $notified;
    }
}
