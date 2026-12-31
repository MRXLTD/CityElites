<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\Currency;
use App\Domain\Billing\Discount;
use App\Domain\Billing\Discounts;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plan;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Referrals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    /**
     * Plans for brands
     *
     * What each costs a month, VAT included, and what it includes: the same
     * features in the same order in every plan. `welcome` is what a new brand
     * starts with for free. With `from`, the code in the link
     * of a brand that brings in another one, `referral` says whose it is and how
     * many free months both get. `sale` is what a new brand pays instead: `off`
     * is "20%" or "€10", `months` how many payments it is for (null = all of
     * them), `until` the last moment to choose it. `prices` has the same for
     * every currency in `currencies` (eur, gbp), the usual one first, and in `year`
     * what a whole year costs when it is paid at once: `full_cents` is twelve
     * months, and what it saves is `off` ("20%", "€100") or `free_months`.
     * `vat_percent` is the VAT that is in each of these prices (0 = not said).
     *
     * @unauthenticated
     *
     * @return array{currency: string, currencies: list<string>, plans: list<array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, prices: list<array{currency: string, price_cents: int, vat_percent: float, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, year: array{price_cents: int, full_cents: int, off: string|null, free_months: int|null}|null}>}>, same: bool, welcome: array{months: int, plan: string}|null, referral: array{name: string, image_url: string|null, months: int}|null}
     */
    public function __invoke(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'string', 'max:12']]);
        $plans = Plans::offered();
        $currencies = Plans::currencies();
        $welcome = Plans::welcome();
        $gift = Plans::referral();
        $by = $gift === null ? null : Referrals::brandOf($data['from'] ?? null);

        return [
            'currency' => 'EUR',
            'currencies' => self::codes($currencies),
            'plans' => $plans->map(fn (Plan $p) => self::describe($p) + [
                'sale' => self::sale($p, Discounts::forNew($p)),
                'prices' => array_map(fn (Currency $in) => ['currency' => $in->value, 'price_cents' => (int) $p->priceIn($in), 'vat_percent' => $in->vat(), 'sale' => self::sale($p, Discounts::forNew($p, $in), $in), 'year' => self::year($p, $in)], $currencies),
            ])->values()->all(),
            /** No plan leaves anything out: say that once instead of three equal lists. */
            'same' => $plans->every(fn (Plan $p) => $p->isComplete()),
            'welcome' => $welcome === null ? null : ['months' => $welcome['months'], 'plan' => (string) $welcome['plan']->name],
            'referral' => $by === null ? null : ['name' => (string) $by->business_name, 'image_url' => $by->profileImageUrl(), 'months' => (int) $gift['months']],
        ];
    }

    /** @param list<Currency> $of @return list<string> */
    public static function codes(array $of): array
    {
        return array_map(fn (Currency $in) => $in->value, $of);
    }

    /** @return array{price_cents: int, off: string, months: int|null, until: string|null}|null */
    public static function sale(Plan $plan, ?Discount $discount, Currency $in = Currency::Eur): ?array
    {
        return $discount === null ? null : [
            'price_cents' => (int) $discount->price((int) $plan->priceIn($in), $in),
            'off' => (string) $discount->off($in),
            'months' => $discount->months === null ? null : (int) $discount->months,
            'until' => $discount->ends_at?->toIso8601String(),
        ];
    }

    /** Paid by the year. @return array{price_cents: int, full_cents: int, off: string|null, free_months: int|null}|null */
    public static function year(Plan $plan, Currency $in): ?array
    {
        $price = $plan->priceIn($in, Period::Year);

        return $price === null ? null : ['price_cents' => $price, 'full_cents' => (int) $plan->priceIn($in) * 12] + $plan->yearSaves($in);
    }

    /** @return array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>} */
    public static function describe(Plan $plan, Currency $in = Currency::Eur): array
    {
        return [
            'slug' => (string) $plan->slug,
            'name' => (string) $plan->name,
            'tagline' => $plan->tagline === null ? null : (string) $plan->tagline,
            'price_cents' => (int) $plan->priceIn($in),
            'features' => $plan->list(),
        ];
    }
}
