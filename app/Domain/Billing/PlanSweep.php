<?php

namespace App\Domain\Billing;

use App\Domain\Notices\Outbox;
use App\Domain\Team\Team;
use App\Mail\PlanMail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What the plans need once a day. */
class PlanSweep
{
    public const WARN_DAYS_BEFORE = 14;

    public function __construct(private readonly Billing $billing, private readonly Discounts $discounts) {}

    /** @return array{warned: int, ended: int, read: int} */
    public function run(): array
    {
        // First what Stripe knows, in case one of its events never arrived.
        $read = $this->readAll();
        foreach (Subscription::query()->with('brand', 'plan', 'next')->where('period', 'year')->where('status', 'active')->whereNull('ends_at')->whereBetween('renews_at', [now(), now()->addDays(Billing::YEAR_ENDS_DAYS)])
            ->where(fn ($q) => $q->whereNotNull('next_plan_id')->orWhere('free_months', '>', 0))->get() as $has) {
            try {
                $this->billing->afterYear($has);
            } catch (Throwable $e) {
                report($e);
            }
        }
        // A discount that is there for the brands that pay, and didn't reach one of them.
        foreach (Discount::query()->open()->where('for_existing', true)->get() as $discount) {
            $this->discounts->giveToPaying($discount, $this->billing);
        }
        $done = ['warned' => $this->warn(), 'ended' => $this->ended(), 'read' => $read];
        DB::table('stripe_events')->where('created_at', '<', now()->subDays(60))->delete();

        return $done;
    }

    private function readAll(): int
    {
        if (! $this->billing->isOpen()) {
            return 0;
        }
        try {
            app(StripeSetup::class)->keepEvents();
        } catch (Throwable $e) {
            report($e);
        }
        $read = 0;
        foreach (Subscription::query()->with('brand')->whereIn('status', ['active', 'trialing', 'past_due', 'unpaid', 'paused'])->get() as $has) {
            try {
                $this->billing->sync($has->brand);
                $read++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $read;
    }

    /** Two weeks before a free time of a month or more is over, unless they pay from then on. */
    private function warn(): int
    {
        $n = 0;
        foreach (PlanGrant::query()->with('brand.user', 'plan')->where('reason', '!=', 'paid')->whereNull('warned_at')->whereBetween('ends_at', [now(), now()->addDays(self::WARN_DAYS_BEFORE)])->get() as $grant) {
            $grant->forceFill(['warned_at' => now()])->save();
            $now = Plans::of($grant->brand);
            // More free time follows, they pay already, or it was only for a few days.
            if (! $now->isFreeTime() || $now->until?->ne($grant->ends_at) || $this->paysOn($grant->brand) || $grant->starts_at->diffInDays($grant->ends_at) < 27) {
                continue;
            }
            $about = ['plan' => $grant->plan->name, 'date' => $grant->ends_at->format('d.m.Y')];
            $this->tell($grant->brand, 'plan_ending', $grant->reason === 'set' ? w('Your time on {plan} ends on {date}', $about) : w('Your free time on {plan} ends on {date}', $about), Plans::free()->isNone() ? w('Choose a plan before that date to go on.') : w('After that you’re on {free}, unless you choose a plan.', ['free' => Plans::free()->name]), PlanMail::ending($grant->brand, $grant->plan, $grant->ends_at, Plans::free()));
            $n++;
        }

        return $n;
    }

    private function paysOn(BrandProfile $brand): bool
    {
        $has = Plans::subscription($brand);

        return $has?->counts() === true && ! $has->isEnding();
    }

    /** It is over, and nothing took its place. */
    private function ended(): int
    {
        $n = 0;
        foreach (PlanGrant::query()->with('brand.user')->where('reason', '!=', 'paid')->whereNull('told_at')->where('ends_at', '<=', now())->get() as $grant) {
            $grant->forceFill(['told_at' => now()])->save();
            $now = Plans::of($grant->brand);
            if ($now->source !== 'free' || $grant->ends_at->lt(now()->subDays(7))) {
                continue;
            }
            $this->tell($grant->brand, 'plan_ended', $now->plan->isNone() ? w('Your free time is over') : w('You’re on {plan} now', ['plan' => $now->plan->name]), $now->plan->isNone() ? w('Choose a plan to go on. Confirmed bookings and live invitations stay as they are.') : w('Your free time is over. Confirmed bookings and live invitations stay as they are.'), PlanMail::ended($grant->brand, $now->plan));
            $n++;
        }

        return $n;
    }

    private function tell(BrandProfile $brand, string $type, string $title, string $body, PlanMail $mail): void
    {
        AppNotification::send($brand->user, $type, $title, $body, '/settings/plan');
        if ($main = Team::main($brand)) {
            Outbox::send($main, $mail);
        }
    }
}
