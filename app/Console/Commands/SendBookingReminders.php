<?php

namespace App\Console\Commands;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The original app's two visit nudges, for v2 bookings: the day before, both
 * sides hear about it; on the day, the creator is told the pass is ready.
 * reminder_sent_at / day_of_notified_at make each one fire once, so the
 * command is safe to run again (a new date clears both).
 */
class SendBookingReminders extends Command
{
    protected $signature = 'collaborations:send-reminders';

    protected $description = 'Remind both parties the day before a confirmed booking, and the creator on the day.';

    public function handle(): int
    {
        $dayBefore = $this->dayBefore();
        $dayOf = $this->dayOf();
        $this->info("Sent {$dayBefore} day-before reminder(s) and {$dayOf} day-of notification(s).");

        return self::SUCCESS;
    }

    private function dayBefore(): int
    {
        $sent = 0;
        foreach ($this->due('reminder_sent_at', now()->addDay()->toDateString()) as $c) {
            if (! $this->claim($c, 'reminder_sent_at')) {
                continue;
            }
            $offer = $c->offer->displayName();
            $creator = $c->influencer->known_as ?: $c->influencer->user->name;
            AppNotification::send($c->influencer->user, 'v2_reminder', $c->brand->business_name ?: 'Visit reminder', "Visit tomorrow: {$offer}", "/bookings/{$c->code}", $c->brand->profileImageUrl(), $c->brand->user);
            AppNotification::send($c->brand->user, 'v2_reminder', $creator, "Visit tomorrow: {$offer}", "/requests/{$c->code}", $c->influencer->profileImageUrl(), $c->influencer->user);
            $sent++;
        }

        return $sent;
    }

    private function dayOf(): int
    {
        $sent = 0;
        foreach ($this->due('day_of_notified_at', now()->toDateString()) as $c) {
            if (! $this->claim($c, 'day_of_notified_at')) {
                continue;
            }
            AppNotification::send(
                $c->influencer->user,
                'v2_reminder',
                $c->brand->business_name ?: 'Visit today',
                'Your visit is today. Open the booking to show your pass.',
                "/bookings/{$c->code}",
                $c->brand->profileImageUrl(),
                $c->brand->user,
            );
            $sent++;
        }

        return $sent;
    }

    /** @return Collection<int, Collaboration> confirmed bookings on that day not yet nudged */
    private function due(string $column, string $date)
    {
        return Collaboration::query()
            ->where('status', Status::Confirmed->value)
            ->whereNull($column)
            ->whereHas('slot', fn ($q) => $q->whereDate('starts_at', $date))
            ->with('offer.campaign', 'brand.user', 'influencer.user')
            ->get()
            ->filter(fn (Collaboration $c) => $c->brand?->user && $c->influencer?->user);
    }

    /** Marks the nudge as sent first, so two overlapping runs never both send it. */
    private function claim(Collaboration $c, string $column): bool
    {
        return DB::table('collaborations')->where('id', $c->id)->whereNull($column)->update([$column => now()]) === 1;
    }
}
