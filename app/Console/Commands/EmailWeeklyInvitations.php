<?php

namespace App\Console\Commands;

use App\Domain\Notices\InvitationMatch;
use App\Domain\Notices\NoticeKind;
use App\Domain\Notices\Outbox;
use App\Mail\WeeklyInvitationsMail;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Domain\Words\Words;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** The week's overview of new invitations that suit a creator, on Thursday at ten in their own time. Runs every hour. */
class EmailWeeklyInvitations extends Command
{
    protected $signature = 'invitations:weekly-email {--now : whatever the day and hour}';

    protected $description = 'Email creators the week\'s new invitations that suit them.';

    public function handle(InvitationMatch $match): int
    {
        // Somewhere it is Thursday from Wednesday noon to Friday noon.
        if (! $this->option('now') && abs(now()->dayOfWeekIso - (int) config('notices.weekly_day')) > 1) {
            return self::SUCCESS;
        }
        $offers = InvitationMatch::published(7)->get();
        $sent = 0;
        if ($offers->isNotEmpty()) {
            InfluencerProfile::query()->whereNotNull('profile_completed_at')
                ->whereHas('user', fn (Builder $u) => $u->where('account_type', 'influencer')->where('account_status', '>=', 2)->whereNull('suspended_at')->whereNull('paused_at')
                    ->where(fn (Builder $w) => $w->whereNull('digest_sent_at')->orWhere('digest_sent_at', '<', now()->subDays(5))))
                ->with('user', 'locations.location')->orderBy('id')
                ->each(function (InfluencerProfile $creator) use ($match, $offers, &$sent) {
                    $there = now(InvitationMatch::timezone($creator));
                    $due = $this->option('now') || ($there->dayOfWeekIso === (int) config('notices.weekly_day') && $there->hour === (int) config('notices.weekly_hour'));
                    if (! $due || ! NoticeKind::wants($creator->user, 'invitations', 'email')) {
                        return;
                    }
                    $suiting = $match->suiting($creator, $offers);
                    if ($suiting->isEmpty()) {
                        return;
                    }
                    $creator->user->forceFill(['digest_sent_at' => now()])->save();
                    $shown = $suiting->take((int) config('notices.weekly_shown'))->map(fn (Offer $o) => Words::to($creator->user, fn () => self::row($o)))->values()->all();
                    Outbox::send($creator->user, new WeeklyInvitationsMail($creator->user, $shown, $suiting->count()));
                    $sent++;
                });
        }
        $this->info("Weekly invitations: {$sent} email(s).");

        return self::SUCCESS;
    }

    /** @return array{title: string, brand: string, place: string, dates: string, image: string|null, url: string} */
    private static function row(Offer $offer): array
    {
        $places = $offer->eligibleLocations();
        $slots = $offer->bookingSlots->where('is_blackout', false)->filter(fn ($s) => $s->starts_at->isFuture())->sortBy('starts_at')->values();
        $first = $slots->first();
        $day = $first ? ($first->any_time ? $first->starts_at : $first->starts_at->copy()->setTimezone($places->first()?->timezone ?: 'UTC'))->format('d.m.Y') : '';
        $image = $offer->imageUrls()[0] ?? null;

        return [
            'title' => (string) $offer->displayName(),
            'brand' => (string) $offer->brandProfile->business_name,
            'place' => $places->pluck('city')->filter()->unique()->take(3)->implode(', '),
            'dates' => $slots->count() > 1 ? w('{count} dates from {day}', ['count' => $slots->count(), 'day' => $day]) : $day,
            'image' => $image ? url($image) : null,
            'url' => url('/discover/'.$offer->code),
        ];
    }
}
