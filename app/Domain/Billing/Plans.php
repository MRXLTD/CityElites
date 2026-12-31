<?php

namespace App\Domain\Billing;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\Offer;
use App\Support\Options;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Which plan a brand is on and what that includes. The best of what it pays for
 * and what it was given counts; with neither it is on the free plan. A plan only
 * ever stops something new: what is there stays, confirmed bookings above all
 * (user decision 2026-12-25).
 */
final class Plans
{
    public const WELCOME_MONTHS = 3;

    public const REFERRAL_MONTHS = 1;

    /** Every plan, read once per request. */
    public const ALL = 'app.plans';

    /** @return Collection<int, Plan> those brands can choose, the cheapest first */
    public static function offered(): Collection
    {
        return self::all()->where('offered', true)->values();
    }

    /** Where everybody is who pays nothing: the plan without a price, or none at all while there isn't one. */
    public static function free(): Plan
    {
        return self::all()->firstWhere('price_cents', 0) ?? Plan::none();
    }

    /** What new brands start with, or null when the admin has switched it off. @return array{plan: Plan, months: int}|null */
    public static function welcome(): ?array
    {
        return self::present('plans.welcome_months', self::WELCOME_MONTHS, 'plans.welcome_plan');
    }

    /** What both sides get when a business a brand brought in pays for the first time. @return array{plan: Plan, months: int}|null */
    public static function referral(): ?array
    {
        return self::present('plans.referral_months', self::REFERRAL_MONTHS, 'plans.referral_plan');
    }

    /** @return array{plan: Plan, months: int}|null */
    private static function present(string $monthsKey, int $months, string $planKey): ?array
    {
        $months = (int) Options::get($monthsKey, $months);
        $plan = self::all()->find(Options::get($planKey)) ?? self::all()->last();

        return $months > 0 && ! $plan->isFree() ? ['plan' => $plan, 'months' => $months] : null;
    }

    public static function of(BrandProfile $brand): CurrentPlan
    {
        $grants = self::grants($brand);
        $paid = self::subscription($brand);

        $found = $grants->filter(fn (PlanGrant $g) => $g->starts_at->lte(now()))->map(fn (PlanGrant $g) => new CurrentPlan($g->plan, $g->reason, $g->ends_at));
        // Our team chose another plan until the paid time is over: that one counts, up or down.
        $set = $grants->contains(fn (PlanGrant $g) => $g->reason === 'set' && $g->starts_at->lte(now()));
        if ($paid?->counts() && $paid->plan && ! ($set && $paid->isEnding())) {
            $found->push(new CurrentPlan($paid->plan, 'subscription', $paid->isEnding() ? $paid->ends_at : null));
        }
        // The dearest one; of two alike the one that lasts longer.
        $best = $found->sort(fn (CurrentPlan $a, CurrentPlan $b) => [$b->plan->price_cents, $b->until?->timestamp ?? PHP_INT_MAX] <=> [$a->plan->price_cents, $a->until?->timestamp ?? PHP_INT_MAX])->first();
        if ($best === null) {
            return new CurrentPlan(self::free(), 'free');
        }

        return $best->until === null ? $best : new CurrentPlan($best->plan, $best->source, self::follows($grants, $best->plan, $best->until));
    }

    /** Free months one after the other are one free time. @param Collection<int, PlanGrant> $grants */
    private static function follows(Collection $grants, Plan $plan, Carbon $until): Carbon
    {
        foreach ($grants as $g) {
            if ($g->plan->price_cents >= $plan->price_cents && $g->starts_at->lte($until) && $g->ends_at->gt($until)) {
                $until = $g->ends_at;
            }
        }

        return $until;
    }

    /** Until when a brand has this plan or a better one without paying; null when it hasn't. */
    public static function freeUntil(BrandProfile $brand, Plan $plan): ?Carbon
    {
        $until = self::follows(self::grants($brand), $plan, now());

        return $until->gt(now()->addSecond()) ? $until : null;
    }

    /** @return Collection<int, PlanGrant> running and still to come, the first to end first */
    public static function grants(BrandProfile $brand): Collection
    {
        return PlanGrant::query()->with('plan')->where('brand_profile_id', $brand->id)->where('ends_at', '>', now())->orderBy('ends_at')->get();
    }

    public static function subscription(BrandProfile $brand): ?Subscription
    {
        return Subscription::query()->with('plan')->where('brand_profile_id', $brand->id)->first();
    }

    // ---- euro or pound ------------------------------------------------

    /** What can be chosen, the usual one first: pounds once every plan on offer has a price in them. @return list<Currency> */
    public static function currencies(): array
    {
        $paid = self::offered()->reject(fn (Plan $p) => $p->isFree());

        return $paid->isNotEmpty() && $paid->every(fn (Plan $p) => $p->priceIn(Currency::Gbp) !== null) ? Currency::cases() : [Currency::Eur];
    }

    /** What this brand pays in, fixed with its first paid plan (user decision 2026-12-30); null = it may still choose. */
    public static function currencyOf(BrandProfile $brand): ?Currency
    {
        $has = self::subscription($brand);

        return $has?->stripe_subscription_id === null ? null : $has->in();
    }

    // ---- what a plan allows ------------------------------------------

    /** Whether one more would be all right. */
    public static function allows(BrandProfile $brand, Feature $feature, int $more = 1): bool
    {
        $plan = self::of($brand)->plan;
        $limit = $plan->limit($feature);

        return $plan->includes($feature) && ($limit === null || self::used($brand, $feature) + $more <= $limit);
    }

    /**
     * What this brand would get with another plan: everything its own leaves
     * out or has used up, each with the cheapest plan on offer that has room.
     * The apps show it in the place of what is missing (user decision 2026-12-30).
     *
     * @return list<array{feature: string, plan: string, text: string, photo: string}>
     */
    public static function upgrades(BrandProfile $brand): array
    {
        $has = self::of($brand)->plan;
        $found = [];
        foreach (Feature::cases() as $feature) {
            $used = self::used($brand, $feature);
            $room = fn (Plan $p): bool => $p->includes($feature) && ($p->limit($feature) === null || $used < $p->limit($feature));
            $plan = $room($has) ? null : self::offered()->reject(fn (Plan $p) => $p->isFree())->first(fn (Plan $p) => $p->price_cents > $has->price_cents && $room($p));
            if ($plan !== null) {
                $found[] = ['feature' => $feature->value, 'plan' => (string) $plan->name, 'text' => $feature->opens(), 'photo' => $feature->photo()];
            }
        }

        return $found;
    }

    /** For lists of many brands' invitations: whether a date can be booked at once. */
    public static function hasInstantBook(BrandProfile $brand): bool
    {
        // As long as every plan has it, nobody's plan has to be looked up.
        return (! self::free()->isNone() && self::all()->every(fn (Plan $p) => $p->includes(Feature::InstantBook))) || self::allows($brand, Feature::InstantBook);
    }

    /** @return Collection<int, Plan> */
    private static function all(): Collection
    {
        if (! app()->bound(self::ALL)) {
            app()->instance(self::ALL, Plan::query()->inOrder()->get());
        }

        return app(self::ALL);
    }

    /** Refuses what the plan leaves out. `$more` is how many would be added. */
    public static function require(BrandProfile $brand, Feature $feature, int $more = 1): void
    {
        $plan = self::of($brand)->plan;
        if (! $plan->includes($feature)) {
            throw PlanException::limit($feature, $plan, null);
        }
        $limit = $plan->limit($feature);
        if ($limit !== null && self::used($brand, $feature) + $more > $limit) {
            throw PlanException::limit($feature, $plan, $limit);
        }
    }

    /** How many a brand has now, or had since the 1st of the month. */
    public static function used(BrandProfile $brand, Feature $feature): int
    {
        $bookings = fn () => Collaboration::query()->where('brand_profile_id', $brand->id);

        return match ($feature) {
            Feature::LiveInvitations => Offer::query()->bookable()->where('brand_profile_id', $brand->id)->where('status', 'active')->count(),
            Feature::Bookings => $bookings()->where('confirmed_at', '>=', now()->startOfMonth())->count(),
            Feature::Invites => $bookings()->where('initiated_by', 'brand')->where('created_at', '>=', now()->startOfMonth())->count(),
            Feature::Locations => $brand->locations()->count(),
            Feature::Team => TeamMember::query()->where('brand_profile_id', $brand->id)->count() + TeamInvite::query()->where('brand_profile_id', $brand->id)->where('expires_at', '>', now())->count(),
            default => 0,
        };
    }

    // ---- free time ---------------------------------------------------

    /** The first months of a new brand, once, from the day it is let in. */
    public static function welcomeBrand(BrandProfile $brand): void
    {
        $gift = self::welcome();
        if ($gift === null || PlanGrant::query()->where('brand_profile_id', $brand->id)->where('reason', 'welcome')->exists()) {
            return;
        }
        self::grant($brand, $gift['plan'], $gift['months'], 'welcome');
    }

    /**
     * The plan without a price has got one. Whoever is on it keeps it for a month
     * more and hears about it, so that nobody is without a plan overnight.
     *
     * @return int how many brands
     */
    public static function endFree(Plan $was): int
    {
        $n = 0;
        foreach (BrandProfile::query()->whereNotNull('approved_at')->with('user')->get() as $brand) {
            if (self::of($brand)->source !== 'free') {
                continue;
            }
            $until = self::grant($brand, $was, 1, 'notice')->ends_at->format('d.m.Y');
            $in = self::currencyOf($brand) ?? Currency::Eur;
            AppNotification::send($brand->user, 'plan_ending', w('{was} costs {money} a month from {until}', ['was' => $was->name, 'money' => $in->money($was->priceIn($in) ?? $was->price_cents), 'until' => $until]), w('Until then nothing changes for you, and nothing is charged by itself. Choose a plan before that date to go on.'), '/settings/plan');
            $n++;
        }

        return $n;
    }

    /** Time on a plan, after what the brand already has of it. */
    public static function grant(BrandProfile $brand, Plan $plan, int $months, string $reason, ?int $by = null, ?string $note = null, ?int $fromBrandId = null, ?Carbon $from = null): PlanGrant
    {
        $from ??= self::freeUntil($brand, $plan) ?? now();

        return PlanGrant::query()->create([
            'brand_profile_id' => $brand->id,
            'plan_id' => $plan->id,
            'reason' => $reason,
            'starts_at' => $from,
            'ends_at' => $from->copy()->addMonthsNoOverflow($months),
            'note' => $note,
            'granted_by' => $by,
            'from_brand_id' => $fromBrandId,
        ]);
    }
}
