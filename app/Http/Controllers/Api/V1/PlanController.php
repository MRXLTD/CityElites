<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\Discount;
use App\Domain\Billing\Discounts;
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
     * What each costs a month, without VAT, and what it includes: the same
     * features in the same order in every plan. `welcome` is what a new brand
     * starts with for free. With `from`, the code in the link
     * of a brand that brings in another one, `referral` says whose it is and how
     * many free months both get. `sale` is what a new brand pays instead: `off`
     * is "20%" or "€10", `months` how many payments it is for (null = all of
     * them), `until` the last moment to choose it.
     *
     * @unauthenticated
     *
     * @return array{currency: string, plans: list<array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null}>, same: bool, welcome: array{months: int, plan: string}|null, referral: array{name: string, image_url: string|null, months: int}|null}
     */
    public function __invoke(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'string', 'max:12']]);
        $plans = Plans::offered();
        $welcome = Plans::welcome();
        $gift = Plans::referral();
        $by = $gift === null ? null : Referrals::brandOf($data['from'] ?? null);

        return [
            'currency' => 'EUR',
            'plans' => $plans->map(fn (Plan $p) => self::describe($p) + ['sale' => self::sale($p, Discounts::forNew($p))])->values()->all(),
            /** No plan leaves anything out: say that once instead of three equal lists. */
            'same' => $plans->every(fn (Plan $p) => $p->isComplete()),
            'welcome' => $welcome === null ? null : ['months' => $welcome['months'], 'plan' => (string) $welcome['plan']->name],
            'referral' => $by === null ? null : ['name' => (string) $by->business_name, 'image_url' => $by->profileImageUrl(), 'months' => (int) $gift['months']],
        ];
    }

    /** @return array{price_cents: int, off: string, months: int|null, until: string|null}|null */
    public static function sale(Plan $plan, ?Discount $discount): ?array
    {
        return $discount === null ? null : [
            'price_cents' => (int) $discount->price($plan->price_cents),
            'off' => (string) $discount->off(),
            'months' => $discount->months === null ? null : (int) $discount->months,
            'until' => $discount->ends_at?->toIso8601String(),
        ];
    }

    /** @return array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>} */
    public static function describe(Plan $plan): array
    {
        return [
            'slug' => (string) $plan->slug,
            'name' => (string) $plan->name,
            'tagline' => $plan->tagline === null ? null : (string) $plan->tagline,
            'price_cents' => (int) $plan->price_cents,
            'features' => $plan->list(),
        ];
    }
}
