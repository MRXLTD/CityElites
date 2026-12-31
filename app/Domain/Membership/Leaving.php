<?php

namespace App\Domain\Membership;

use App\Domain\Words\Words;
use App\Domain\Billing\Billing;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Removal;
use App\Domain\Collaboration\Status;
use App\Domain\Team\Team;
use App\Mail\PausedCardWarningMail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Leaving the club (user decision 2026-12-18): pause, or cancel the card.
 *
 * Pause: signed out everywhere, no notifications sent; signing in again
 * reactivates, and the app welcomes them back once (user decision 2026-12-25).
 * A card paused for a year is cancelled, with a branded warning email
 * (Reactivate button) a week before. Cancel: the account goes (Removal), its
 * holder is kept in cancelled_cards.
 */
class Leaving
{
    public const PAUSE_DAYS = 365;

    public const WARN_DAYS_BEFORE = 7;

    public function __construct(private readonly Removal $removal, private readonly CollaborationMachine $machine) {}

    /**
     * Bookings to finish or cancel before the card can rest (user decision 2026-12-25).
     *
     * @return Collection<int, Collaboration>
     */
    public function openBookings(User $user): Collection
    {
        return $this->bookings($user)->whereIn('status', [Status::Confirmed->value, Status::CheckedIn->value, Status::Delivered->value, Status::Disputed->value])
            ->with('offer', 'brand', 'influencer.user', 'slot')->orderBy('id')->get();
    }

    private function bookings(User $user): Builder
    {
        return Collaboration::query()->where($user->account_type === 'brand' ? 'brand_profile_id' : 'influencer_profile_id', ($user->brandProfile ?? $user->influencerProfile)?->id ?? 0);
    }

    /** Undecided requests end; with bookings still open it refuses. */
    public function pause(User $user): void
    {
        if ($this->openBookings($user)->isNotEmpty()) {
            throw CollaborationException::openBookings();
        }
        // Nobody pays while they are away: the plan runs out, and they can keep it if they are back before.
        if ($user->account_type === 'brand' && ($has = Plans::subscription($user->brandProfile))?->isRunning() && ! $has->isEnding()) {
            app(Billing::class)->cancel($user->brandProfile);
        }
        foreach ($this->bookings($user)->whereIn('status', [Status::Requested->value, Status::Waitlisted->value])->get() as $c) {
            $c->receiverUserId() === $user->id ? $this->machine->decline($c, $user) : $this->machine->cancel($c, $user);
        }
        $user->forceFill(['paused_at' => now(), 'pause_warned_at' => null])->saveQuietly();
        $user->signOutEverywhere();
        // Everyone in a brand's team: the first who logs in to it again brings it back.
        if ($user->account_type === 'brand' && $brand = $user->brandProfile) {
            foreach (Team::of($brand) as $seat) {
                $seat->user->signOutEverywhere();
                $seat->user->forceFill(['current_brand_id' => null])->saveQuietly();
            }
        }
    }

    public function resume(User $user): void
    {
        if ($user->paused_at !== null) {
            $user->forceFill(['paused_at' => null, 'pause_warned_at' => null, 'resumed_at' => now()])->saveQuietly();
        }
    }

    public function cancel(User $user, ?string $reason, string $how = 'member'): void
    {
        $this->removal->user($user, 'The member left', $how, $reason);
    }

    /** Daily: warn a week before a year paused, then cancel. @return array{warned: int, cancelled: int} */
    public function sweep(): array
    {
        $warned = 0;
        $cancelled = 0;
        $warnBefore = now()->subDays(self::PAUSE_DAYS - self::WARN_DAYS_BEFORE);

        User::query()->whereNotNull('paused_at')->whereNull('pause_warned_at')->where('paused_at', '<=', $warnBefore)
            ->each(function (User $user) use (&$warned) {
                if ($box = $user->mailbox()) {
                    Mail::to($box->email)->locale(Words::ofEmail((string) $box->email))->send(new PausedCardWarningMail($user, $user->paused_at->copy()->addDays(self::PAUSE_DAYS)));
                }
                $user->forceFill(['pause_warned_at' => now()])->saveQuietly();
                $warned++;
            });

        User::query()->whereNotNull('paused_at')->whereNotNull('pause_warned_at')
            ->where('paused_at', '<=', now()->subDays(self::PAUSE_DAYS))
            ->where('pause_warned_at', '<=', now()->subDays(self::WARN_DAYS_BEFORE))
            ->each(function (User $user) use (&$cancelled) {
                $this->cancel($user, null, 'inactive');
                $cancelled++;
            });

        return ['warned' => $warned, 'cancelled' => $cancelled];
    }
}
