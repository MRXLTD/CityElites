<?php

namespace App\Domain\Billing;

use App\Models\AppNotification;
use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Which discount counts for whom, and putting it on at Stripe. */
class Discounts
{
    /** The open ones, read once per request. */
    public const OPEN = 'app.discounts';

    private const USES = 'plan_discount_uses';

    public function __construct(private readonly Stripe $stripe) {}

    /** @return Collection<int, Discount> */
    private static function open(): Collection
    {
        if (! app()->bound(self::OPEN)) {
            app()->instance(self::OPEN, Discount::query()->open()->get());
        }

        return app(self::OPEN)->filter(fn (Discount $d) => $d->isOpen());
    }

    /** For somebody who isn't here yet: what the price list shows. */
    public static function forNew(Plan $plan, Currency $in = Currency::Eur): ?Discount
    {
        return self::best(self::open()->filter(fn (Discount $d) => $d->for_new), $plan, $in);
    }

    /** What this brand would get, if it chose the plan now. */
    public static function forBrand(BrandProfile $brand, Plan $plan, Currency $in = Currency::Eur): ?Discount
    {
        $has = Plans::subscription($brand);
        // One they have goes with them to every plan it is for.
        if ($has?->isRunning() && $has->discount?->covers($plan, $in) && ($has->sale_until === null || $has->sale_until->isFuture())) {
            return $has->discount;
        }

        $open = self::open()->filter(fn (Discount $d) => $d->isFor($brand, $has?->stripe_subscription_id !== null));
        if ($open->isEmpty()) {
            return null;
        }
        $had = DB::table(self::USES)->where('brand_profile_id', $brand->id)->pluck('discount_id')->all();

        return self::best($open->reject(fn (Discount $d) => in_array($d->id, $had, true)), $plan, $in);
    }

    /** They have it, and with that they have had it. */
    public static function used(Discount $discount, BrandProfile $brand): void
    {
        DB::table(self::USES)->insertOrIgnore(['discount_id' => $discount->id, 'brand_profile_id' => $brand->id, 'created_at' => now()]);
    }

    /** @return array<int, int> discount => how many brands have or had it */
    public static function counts(): array
    {
        return DB::table(self::USES)->selectRaw('discount_id, count(*) as n')->groupBy('discount_id')->pluck('n', 'discount_id')->all();
    }

    /** @param Collection<int, Discount> $of */
    private static function best(Collection $of, Plan $plan, Currency $in): ?Discount
    {
        // Of two alike the one that lasts longer.
        $price = (int) $plan->priceIn($in);

        return $of->filter(fn (Discount $d) => $d->covers($plan, $in))
            ->sort(fn (Discount $a, Discount $b) => [$a->price($price, $in), $b->months ?? PHP_INT_MAX] <=> [$b->price($price, $in), $a->months ?? PHP_INT_MAX])->first();
    }

    /**
     * Its coupon for so many months (null = for good). There is one for every
     * length, made when it is needed the first time; an amount has one of its
     * own for each currency, as Stripe takes it off no other.
     */
    public function coupon(Discount $discount, ?int $months, Currency $in = Currency::Eur): string
    {
        $amount = $discount->percent === null;
        $id = $discount->code.($amount && $in !== Currency::Eur ? '-'.strtoupper($in->value) : '').'-'.($months ?? 'ALWAYS');
        try {
            $this->stripe->post('coupons', [
                'id' => $id,
                // Stands on the page where they pay and on every invoice.
                'name' => $discount->name,
                'percent_off' => $discount->percent,
                'amount_off' => $amount ? $discount->amount($in) : null,
                'currency' => $amount ? $in->value : null,
                'duration' => $months === null ? 'forever' : 'repeating',
                'duration_in_months' => $months,
                'applies_to' => ['products' => Plan::query()->whereKey($discount->plan_ids)->whereNotNull('stripe_product_id')->orderBy('id')->pluck('stripe_product_id')->all()],
                'metadata' => ['discount' => (string) $discount->id],
            ]);
        } catch (StripeException $e) {
            if ($e->reason !== 'resource_already_exists') {
                throw $e;
            }
        }

        return $id;
    }

    /** On a subscription that runs: from its next payment on, instead of what it had. */
    public function put(Subscription $on, Discount $discount, ?int $payments = null, ?Carbon $firstPayment = null): void
    {
        $lasts = $discount->lasts($firstPayment ?? $on->renews_at ?? now(), $payments);
        $this->stripe->post("subscriptions/{$on->stripe_subscription_id}", ['discounts' => [['coupon' => $this->coupon($discount, $lasts, $on->in())]]]);
    }

    /** What they have already lasts longer: the new one waits until that is over. */
    private function endsSooner(Discount $discount, Subscription $has): bool
    {
        if (! $has->hasSale() || $discount->months === null) {
            return false;
        }

        return $has->sale_until === null || ($has->renews_at ?? now())->copy()->addMonthsNoOverflow($discount->months)->lt($has->sale_until);
    }

    /**
     * For the brands that pay already: onto their subscriptions, unless they
     * have as good a price. Whatever fails comes again with the daily sweep.
     */
    public function giveToPaying(Discount $discount, Billing $billing): int
    {
        if (! $discount->for_existing || ! $discount->isOpen() || ! $billing->isOpen()) {
            return 0;
        }
        $given = 0;
        $all = Subscription::query()->with('brand.user', 'plan', 'discount')->whereIn('status', ['active', 'trialing'])->whereNull('ends_at')
            ->whereNotIn('brand_profile_id', DB::table(self::USES)->where('discount_id', $discount->id)->select('brand_profile_id'))->get();
        foreach ($all as $has) {
            // Off a month's price: a year has a saving of its own.
            if ($has->by() === Period::Year || ! $discount->covers($has->plan, $has->in()) || $discount->price((int) $has->price_cents, $has->in()) >= $has->pays() || $this->endsSooner($discount, $has)) {
                continue;
            }
            try {
                $this->put($has, $discount);
                $billing->sync($has->brand);
                $given++;
                $time = match ($discount->months) {
                    null => 'for as long as you keep your plan',
                    1 => 'your next payment',
                    default => "your next {$discount->months} payments",
                };
                AppNotification::send($has->brand->user, 'plan_gift', w('{off} off {plan}', ['off' => $discount->off($has->in()), 'plan' => $has->plan->name]), w('{discount}: {off} off {time}. There’s nothing you need to do.', ['discount' => $discount->name, 'off' => $discount->off($has->in()), 'time' => $time]), '/settings/plan');
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $given;
    }
}
