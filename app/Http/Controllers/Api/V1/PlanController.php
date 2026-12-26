<?php

namespace App\Http\Controllers\Api\V1;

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
     * starts with for free. Creators never pay. With `from`, the code in the link
     * of a brand that brings in another one, `referral` says whose it is and how
     * many free months both get.
     *
     * @unauthenticated
     *
     * @return array{currency: string, plans: list<array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>}>, same: bool, welcome: array{months: int, plan: string}|null, referral: array{name: string, image_url: string|null, months: int}|null}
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
            'plans' => $plans->map(fn (Plan $p) => self::describe($p))->values()->all(),
            /** No plan leaves anything out: say that once instead of three equal lists. */
            'same' => $plans->every(fn (Plan $p) => $p->isComplete()),
            'welcome' => $welcome === null ? null : ['months' => $welcome['months'], 'plan' => (string) $welcome['plan']->name],
            'referral' => $by === null ? null : ['name' => (string) $by->business_name, 'image_url' => $by->profileImageUrl(), 'months' => (int) $gift['months']],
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
