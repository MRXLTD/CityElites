<?php

namespace App\Domain\Billing;

use App\Services\EnvFileService;
use App\Support\Options;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Plans → Connect Stripe: with the account's secret key everything the
 * plans need there is set up from here (products, prices, the address for
 * events, the customer pages), and can be again at any time.
 */
class StripeSetup
{
    /** What Stripe tells us about (Billing::handle). */
    public const EVENTS = [
        'checkout.session.completed',
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'customer.subscription.paused', 'customer.subscription.resumed',
        'invoice.paid', 'invoice.payment_failed', 'invoice.payment_action_required', 'invoice.voided', 'invoice.marked_uncollectible',
        'charge.refunded',
    ];

    public function __construct(private readonly Stripe $stripe, private readonly EnvFileService $env) {}

    public function isConnected(): bool
    {
        return $this->stripe->isConnected() && Options::get('stripe.connected_at') !== null;
    }

    /** With a new key, or once more with the one that is there. */
    public function connect(?string $secret = null): void
    {
        $before = config('services.stripe.secret');
        if ($secret !== null) {
            config(['services.stripe.secret' => $secret]);
        }
        try {
            // A wrong key shows here, before anything is changed.
            $this->stripe->get('products', ['limit' => 1]);
            $this->leaveOldAccount();
            foreach (Plan::query()->inOrder()->get() as $plan) {
                $this->publish($plan);
            }
            $this->pages();
            [$webhookId, $webhook] = $this->webhook();
        } catch (\Throwable $e) {
            config(['services.stripe.secret' => $before]);
            throw $e;
        }
        // The sandbox's account is made up: nothing to write down.
        if (! config('services.stripe.fake')) {
            $this->env->write(['STRIPE_SECRET' => (string) config('services.stripe.secret'), 'STRIPE_WEBHOOK_SECRET' => $webhook]);
        }
        config(['services.stripe.webhook_secret' => $webhook]);
        if ($secret !== null && filled($before) && $before !== $secret) {
            $this->partFrom((string) $before);
        }
        Options::set('stripe.webhook', $webhookId);
        Options::set('stripe.events', implode(',', self::EVENTS));
        Options::set('stripe.connected_at', now()->toIso8601String());
    }

    /**
     * A plan as a product with a price for the month and one for the year.
     * Stripe never changes the amount of a price: a new one is made, and who
     * pays the old one goes on paying it.
     */
    public function publish(Plan $plan): void
    {
        if ($plan->isFree()) {
            // It had a price before: nobody can pay for it any more.
            foreach (array_filter([$plan->stripe_price_id ? $plan->stripe_product_id : null, $plan->stripe_year_product_id]) as $id) {
                try {
                    $this->stripe->post("products/{$id}", ['active' => false]);
                } catch (StripeException $e) {
                    if (! $e->isMissing()) {
                        throw $e;
                    }
                }
            }

            return;
        }
        $this->product($plan, Period::Month);
        // By the year: a product of its own, or a discount on months would count for it too.
        if ($plan->year_off_kind !== null || $plan->stripe_year_product_id !== null) {
            $this->product($plan, Period::Year);
        }
    }

    private function product(Plan $plan, Period $by): void
    {
        $kept = $by === Period::Year ? 'stripe_year_product_id' : 'stripe_product_id';
        $product = array_filter(['name' => config('app.name').' '.$plan->name.($by === Period::Year ? ', a year' : ''), 'description' => $plan->tagline, 'images' => [self::icon($plan)], 'metadata' => ['plan' => $plan->slug, 'period' => $by->value]]);
        $known = false;
        if ($plan->{$kept}) {
            try {
                $this->stripe->post("products/{$plan->{$kept}}", $product + ['active' => true]);
                $known = true;
            } catch (StripeException $e) {
                if (! $e->isMissing()) {
                    throw $e;
                }
            }
        }
        if (! $known) {
            $none = array_fill_keys(array_merge(...array_map(fn (Currency $in) => Plan::stripeColumns($in, $by), Currency::cases())), null);
            $plan->forceFill([$kept => $this->stripe->post('products', $product)['id']] + $none)->save();
        }
        foreach (Currency::cases() as $in) {
            $this->price($plan, $in, $by);
        }
    }

    /** Beside the plan on Stripe's pages, which round its corners: our crown, the largest plan's on the accent as on our own page. */
    private static function icon(Plan $plan): string
    {
        $top = $plan->price_cents >= (int) Plan::query()->max('price_cents');

        return rtrim((string) config('app.url'), '/').'/gfx/images/'.($top ? 'plan-top.png' : 'plan.png');
    }

    /** One price for each currency, so that a subscription always says its own amount. */
    private function price(Plan $plan, Currency $in, Period $by): void
    {
        [$id, $cents] = Plan::stripeColumns($in, $by);
        $old = $plan->{$id};
        $wanted = $plan->priceIn($in, $by);
        if ($old === null ? $wanted === null : $plan->{$cents} === $wanted && ($wanted === null || $this->includesVat($old))) {
            return;
        }

        $new = $wanted === null ? null : $this->stripe->post('prices', [
            'product' => $by === Period::Year ? $plan->stripe_year_product_id : $plan->stripe_product_id,
            'currency' => $in->value,
            'unit_amount' => $wanted,
            'recurring' => ['interval' => $by->value],
            // What we show is what they pay, VAT included (user decision 2026-12-31).
            'tax_behavior' => 'inclusive',
            'lookup_key' => 'plan_'.$plan->slug.($by === Period::Year ? '_year' : '').($in === Currency::Eur ? '' : '_'.$in->value),
            'transfer_lookup_key' => true,
        ])['id'];
        $plan->forceFill([$id => $new, $cents => $wanted])->save();
        if ($old !== null) {
            $this->stripe->post("prices/{$old}", ['active' => false]);
        }
    }

    /** Prices from before 2026-12-31 were without; Stripe never changes that of a price, so another one takes its place. */
    private function includesVat(string $price): bool
    {
        try {
            return $this->stripe->get("prices/{$price}")['tax_behavior'] === 'inclusive';
        } catch (StripeException $e) {
            return $e->isMissing() ? false : throw $e;
        }
    }

    /** After a change of names or prices: the page that confirms a dearer plan has to know them. */
    public function pages(): void
    {
        $about = [
            'business_profile' => ['headline' => 'Your plan with '.config('app.name'), 'privacy_policy_url' => $this->url('/privacy'), 'terms_of_service_url' => $this->url('/terms')],
            'default_return_url' => $this->url('/settings/plan'),
        ];
        $this->page('stripe.portal', $about + ['features' => [
            'customer_update' => ['enabled' => true, 'allowed_updates' => ['email', 'name', 'address', 'phone', 'tax_id']],
            'invoice_history' => ['enabled' => true],
            'payment_method_update' => ['enabled' => true],
            // Both are done in the app, where they say what happens to the bookings.
            'subscription_cancel' => ['enabled' => false],
            'subscription_update' => ['enabled' => false],
        ]]);
        $products = Plan::query()->where('offered', true)->whereNotNull('stripe_price_id')->inOrder()->get()
            ->flatMap(fn (Plan $p) => [
                ['product' => $p->stripe_product_id, 'prices' => array_values(array_filter([$p->stripe_price_id, $p->stripe_gbp_price_id]))],
                ['product' => $p->stripe_year_product_id, 'prices' => array_values(array_filter([$p->stripe_year_price_id, $p->stripe_year_gbp_price_id]))],
            ])->filter(fn (array $of) => $of['prices'] !== [])->values()->all();
        if ($products !== []) {
            $this->page('stripe.portal_change', $about + ['features' => [
                'payment_method_update' => ['enabled' => true],
                'subscription_update' => ['enabled' => true, 'default_allowed_updates' => ['price'], 'proration_behavior' => 'always_invoice', 'products' => $products],
            ]]);
        }
    }

    /** @param array<string, mixed> $data */
    private function page(string $option, array $data): void
    {
        if ($id = Options::get($option)) {
            try {
                $this->stripe->post("billing_portal/configurations/{$id}", $data);

                return;
            } catch (StripeException $e) {
                if (! $e->isMissing()) {
                    throw $e;
                }
            }
        }
        Options::set($option, $this->stripe->post('billing_portal/configurations', $data)['id']);
    }

    /** The account from before, usually the sandbox: it sends us nothing any more. */
    private function partFrom(string $key): void
    {
        $id = Options::get('stripe.webhook');
        if ($id === null) {
            return;
        }
        $now = config('services.stripe.secret');
        config(['services.stripe.secret' => $key]);
        try {
            $this->stripe->delete("webhook_endpoints/{$id}");
        } catch (StripeException) {
            // Its key may be gone already; what it sends is refused anyway.
        } finally {
            config(['services.stripe.secret' => $now]);
        }
    }

    /** Where Stripe sends its events. Its secret is only said once, so an old address of ours is replaced. @return array{string, string} its id and secret */
    private function webhook(): array
    {
        $url = $this->url('/api/v1/stripe/webhook');
        foreach ($this->stripe->get('webhook_endpoints', ['limit' => 100])['data'] ?? [] as $endpoint) {
            if (($endpoint['url'] ?? null) === $url) {
                $this->stripe->delete("webhook_endpoints/{$endpoint['id']}");
            }
        }

        $made = $this->stripe->post('webhook_endpoints', ['url' => $url, 'enabled_events' => self::EVENTS, 'api_version' => Stripe::VERSION, 'description' => (string) config('app.name')]);

        return [(string) $made['id'], (string) $made['secret']];
    }

    /** A new version may want to hear about more: the address there is told once (PlanSweep). */
    public function keepEvents(): void
    {
        $id = Options::get('stripe.webhook');
        $all = implode(',', self::EVENTS);
        if ($id === null || Options::get('stripe.events') === $all) {
            return;
        }
        $this->stripe->post("webhook_endpoints/{$id}", ['enabled_events' => self::EVENTS]);
        Options::set('stripe.events', $all);
    }

    /** From the test account to the live one: what was tried out goes. Brands that really pay are never given up. */
    private function leaveOldAccount(): void
    {
        $live = $this->stripe->isLive();
        if (! $live && Subscription::query()->where('live', true)->exists()) {
            throw new StripeException('Brands have subscriptions in the live account, so a test key can’t replace its key.', 0);
        }
        $old = Subscription::query()->where('live', '!=', $live)->get();
        if ($old->isEmpty() && $one = Subscription::query()->latest('id')->first()) {
            try {
                $this->stripe->get("customers/{$one->stripe_customer_id}");
            } catch (StripeException $e) {
                if (! $e->isMissing()) {
                    throw $e;
                }
                if ($live) {
                    throw new StripeException('This key belongs to another Stripe account than the one brands pay in.', 0);
                }
                $old = Subscription::query()->get();
            }
        }
        DB::transaction(function () use ($old) {
            Invoice::query()->whereIn('brand_profile_id', $old->pluck('brand_profile_id'))->delete();
            PlanGrant::query()->where('reason', 'paid')->whereIn('brand_profile_id', $old->pluck('brand_profile_id'))->delete();
            Subscription::query()->whereKey($old->modelKeys())->delete();
        });
    }

    private function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
