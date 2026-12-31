<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Currency;
use App\Domain\Billing\Discounts;
use App\Domain\Billing\Feature;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plan;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Referrals;
use App\Domain\Billing\Subscription;
use App\Domain\Identity\WebLinks;
use App\Domain\Team\Acting;
use App\Http\Controllers\Api\V1\PlanController as PublicPlanController;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use Illuminate\Http\Request;

/**
 * The brand's plan (Settings → Your plan, user decision 2026-12-25). Money is
 * only ever paid on the payment provider's pages, on the website: the answers
 * of `checkout`, `change` and `details` are addresses to go to.
 */
class PlanController extends Controller
{
    public function __construct(private readonly Billing $billing) {}

    /**
     * Our plan
     *
     * What the brand is on, why (`source`: free, welcome, referral, gift, paid
     * or subscription) and until when; what it uses of it; its subscription;
     * the plans to choose from; its invoices; and its link for bringing in
     * other businesses. `open` is false as long as nobody can pay yet. Prices
     * are in `currency`; as long as the brand may choose, `currencies` has more
     * than one (eur, gbp) and every plan its `prices` in each. The first paid
     * plan decides it for good. The subscription's `period` is month or year;
     * `next` is the plan it goes on with, by the month, when a paid year is over.
     *
     * @return array{currency: string, currencies: list<string>, current: array{slug: string, name: string, source: string, until: string|null, features: list<array{key: string, text: string, included: bool}>, usage: list<array{key: string, label: string, used: int, limit: int}>}, subscription: array{plan: string, slug: string, price_cents: int, period: string, next: array{plan: string, slug: string}|null, status: string, renews_at: string|null, ends_at: string|null, sale: array{price_cents: int, until: string|null}|null, card: string|null}|null, plans: list<array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, prices: list<array{currency: string, price_cents: int, vat_percent: float, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, year: array{price_cents: int, full_cents: int, off: string|null, free_months: int|null}|null}>, buyable: bool, first_charge_at: string|null}>, same: bool, open: bool, invoices: list<array{number: string|null, issued_at: string, total_cents: int, currency: string, url: string|null}>, referral: array{url: string, months: int, brought: int, rewarded: int}|null}
     */
    public function show(Request $request): array
    {
        return $this->present($request);
    }

    /**
     * Our plan on the website
     *
     * For the iPhone app: the address of the website's plan page, already
     * logged in. It works once and for two minutes, so ask right before
     * opening it. `drawer`: it is shown over the app, without the website's
     * menu. Older builds send `app_scheme` instead, for a way back to the app.
     *
     * @return array{url: string}
     */
    public function website(Request $request, WebLinks $links): array
    {
        $data = $request->validate(['app_scheme' => ['nullable', 'string', 'max:100'], 'drawer' => ['nullable', 'boolean']]);

        return ['url' => $links->to(Acting::login($request), '/settings/plan', $data['app_scheme'] ?? null, (bool) ($data['drawer'] ?? false))];
    }

    /**
     * Pay for a plan
     *
     * The address of the payment provider's page. Free time the brand has comes
     * first: nothing is charged before it is over. The page sends them back to
     * `/settings/plan?paid=…`; send that along to `POST /house/plan/refresh`.
     * `currency` counts for the first paid plan only; the brand stays with it.
     * `period` is month (when left out) or year.
     *
     * @return array{url: string}
     */
    public function checkout(Request $request): array
    {
        $data = $request->validate(['plan' => ['required', 'string', 'exists:plans,slug'], 'currency' => ['nullable', 'string', 'in:eur,gbp'], 'period' => ['nullable', 'string', 'in:month,year']]);

        return ['url' => $this->billing->checkout($this->brand($request), $this->plan((string) $data['plan']), Currency::of($data['currency'] ?? null), Period::tryFrom((string) ($data['period'] ?? '')) ?? Period::Month)];
    }

    /**
     * Back from the payment provider
     *
     * Reads the subscription there again. `session` is what the address came
     * back with after paying; leave it out after any other page there.
     *
     * @return array{currency: string, currencies: list<string>, current: array{slug: string, name: string, source: string, until: string|null, features: list<array{key: string, text: string, included: bool}>, usage: list<array{key: string, label: string, used: int, limit: int}>}, subscription: array{plan: string, slug: string, price_cents: int, period: string, next: array{plan: string, slug: string}|null, status: string, renews_at: string|null, ends_at: string|null, sale: array{price_cents: int, until: string|null}|null, card: string|null}|null, plans: list<array{slug: string, name: string, tagline: string|null, price_cents: int, features: list<array{key: string, text: string, included: bool}>, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, prices: list<array{currency: string, price_cents: int, vat_percent: float, sale: array{price_cents: int, off: string, months: int|null, until: string|null}|null, year: array{price_cents: int, full_cents: int, off: string|null, free_months: int|null}|null}>, buyable: bool, first_charge_at: string|null}>, same: bool, open: bool, invoices: list<array{number: string|null, issued_at: string, total_cents: int, currency: string, url: string|null}>, referral: array{url: string, months: int, brought: int, rewarded: int}|null}
     */
    public function refresh(Request $request): array
    {
        $data = $request->validate(['session' => ['nullable', 'string', 'max:255', 'regex:/^cs_[A-Za-z0-9_]+$/']]);
        $this->billing->returned($this->brand($request), $data['session'] ?? null);

        return $this->present($request);
    }

    /**
     * Change to another plan
     *
     * A dearer one answers with the address of the page that shows what the rest
     * of the month costs and takes the payment. A cheaper one is agreed at once
     * and starts when the paid time is over; `url` is null then. With `period`
     * (month or year) also the same plan, paid the other way.
     *
     * @return array{url: string|null}
     */
    public function change(Request $request): array
    {
        $data = $request->validate(['plan' => ['required', 'string', 'exists:plans,slug'], 'period' => ['nullable', 'string', 'in:month,year']]);

        return ['url' => $this->billing->change($this->brand($request), $this->plan((string) $data['plan']), Period::tryFrom((string) ($data['period'] ?? '')))];
    }

    /**
     * End the subscription
     *
     * The plan stays until the time that is paid (or free) is over.
     *
     * @return array{ends_at: string|null}
     */
    public function cancel(Request $request): array
    {
        $brand = $this->brand($request);
        $this->billing->cancel($brand);

        return ['ends_at' => Plans::subscription($brand)?->ends_at?->toIso8601String()];
    }

    /**
     * Keep the subscription after all
     *
     * @return array{renews_at: string|null}
     */
    public function resume(Request $request): array
    {
        $brand = $this->brand($request);
        $this->billing->resume($brand);

        return ['renews_at' => Plans::subscription($brand)?->renews_at?->toIso8601String()];
    }

    /**
     * Card and billing details
     *
     * The address of the payment provider's page for them; with `card` the one
     * that only asks for another card.
     *
     * @return array{url: string}
     */
    public function details(Request $request): array
    {
        $data = $request->validate(['card' => ['sometimes', 'boolean']]);

        return ['url' => $this->billing->details($this->brand($request), (bool) ($data['card'] ?? false))];
    }

    private function brand(Request $request): BrandProfile
    {
        return $request->user()->brandProfile;
    }

    /** What this brand would pay instead; one that runs goes on, so nothing has to be chosen by a day. @return array{price_cents: int, off: string, months: int|null, until: string|null}|null */
    private function sale(BrandProfile $brand, ?Subscription $has, Plan $plan, Currency $in): ?array
    {
        $discount = Discounts::forBrand($brand, $plan, $in);
        $sale = PublicPlanController::sale($plan, $discount, $in);

        return $sale !== null && $has?->hasSale() && $has->discount_id === $discount?->id ? ['months' => null, 'until' => null] + $sale : $sale;
    }

    private function plan(string $slug): Plan
    {
        return Plan::query()->where('slug', $slug)->firstOrFail();
    }

    private function present(Request $request): array
    {
        $brand = $this->brand($request);
        $now = Plans::of($brand);
        $paid = Plans::subscription($brand);
        $fixed = Plans::currencyOf($brand);
        $in = $fixed ?? Currency::Eur;
        $currencies = $fixed === null ? Plans::currencies() : [$fixed];
        $offered = Plans::offered()->filter(fn (Plan $p) => $p->priceIn($in) !== null);
        $gift = Plans::referral();

        return [
            'currency' => $in->value,
            /** More than one: the brand can still choose. */
            'currencies' => PublicPlanController::codes($currencies),
            'current' => [
                'slug' => (string) $now->plan->slug,
                'name' => (string) $now->plan->name,
                'source' => (string) $now->source,
                'until' => $now->until?->toIso8601String(),
                'features' => $now->plan->list(),
                /** Only what the plan limits. Locations and the team are never counted out loud (user decision 2026-12-30). */
                'usage' => array_values(array_map(
                    fn (Feature $f) => ['key' => $f->value, 'label' => $f->counted(), 'used' => Plans::used($brand, $f), 'limit' => (int) $now->plan->limit($f)],
                    array_filter(Feature::cases(), fn (Feature $f) => ! in_array($f, [Feature::Locations, Feature::Team], true) && $now->plan->includes($f) && $now->plan->limit($f) !== null),
                )),
            ],
            'subscription' => $paid?->isRunning() && $paid->plan ? [
                'plan' => (string) $paid->plan->name,
                'slug' => (string) $paid->plan->slug,
                /** For a month or a year, as `period` says. */
                'price_cents' => (int) $paid->price_cents,
                'period' => (string) $paid->by()->value,
                'next' => $paid->next === null ? null : ['plan' => (string) $paid->next->name, 'slug' => (string) $paid->next->slug],
                'status' => (string) $paid->status,
                'renews_at' => $paid->renews_at?->toIso8601String(),
                /** They have ended it: the plan stays until then. */
                'ends_at' => $paid->ends_at?->toIso8601String(),
                /** What is paid instead of `price_cents`; `until` is the first payment in full again. */
                'sale' => $paid->hasSale() ? ['price_cents' => (int) $paid->sale_cents, 'until' => $paid->sale_until?->toIso8601String()] : null,
                'card' => $paid->card_last4 === null ? null : ucfirst((string) $paid->card_brand).' •••• '.$paid->card_last4,
            ] : null,
            'plans' => $offered->map(fn (Plan $p) => PublicPlanController::describe($p, $in) + [
                'sale' => $this->sale($brand, $paid, $p, $in),
                'prices' => array_map(fn (Currency $c) => ['currency' => $c->value, 'price_cents' => (int) $p->priceIn($c), 'vat_percent' => $c->vat(), 'sale' => $this->sale($brand, $paid, $p, $c), 'year' => PublicPlanController::year($p, $c)], $currencies),
                'buyable' => $this->billing->isOpen() && $p->canBeBought($in),
                /** When the first month would be paid, if they chose it now; null = at once. */
                'first_charge_at' => $p->isFree() ? null : $this->billing->firstCharge($brand, $p)?->toIso8601String(),
            ])->values()->all(),
            'same' => $offered->every(fn (Plan $p) => $p->isComplete()),
            'open' => $this->billing->isOpen(),
            'invoices' => Invoice::query()->where('brand_profile_id', $brand->id)->orderByDesc('issued_at')->limit(24)->get()->map(fn (Invoice $i) => [
                'number' => $i->number === null ? null : (string) $i->number,
                'issued_at' => (string) $i->issued_at->toIso8601String(),
                'total_cents' => (int) $i->total_cents,
                'currency' => Currency::of($i->currency)->value,
                'url' => $i->page_url === null ? null : (string) $i->page_url,
            ])->all(),
            /** Null while bringing in others brings nothing (or this brand isn't let in yet). */
            'referral' => $gift === null || ! $brand->isApproved() ? null : [
                'url' => Referrals::url($brand),
                'months' => (int) $gift['months'],
                'brought' => BrandProfile::query()->where('referred_by_id', $brand->id)->count(),
                'rewarded' => BrandProfile::query()->where('referred_by_id', $brand->id)->whereNotNull('referral_rewarded_at')->count(),
            ],
        ];
    }
}
