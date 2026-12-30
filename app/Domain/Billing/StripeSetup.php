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
        'invoice.paid', 'invoice.payment_failed', 'invoice.payment_action_required',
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
        Options::set('stripe.connected_at', now()->toIso8601String());
    }

    /**
     * A plan as a product with one monthly price. Stripe never changes the
     * amount of a price: a new one is made, and who pays the old one goes on
     * paying it.
     */
    public function publish(Plan $plan): void
    {
        if ($plan->isFree()) {
            // It had a price before: nobody can pay for it any more.
            if ($plan->stripe_product_id && $plan->stripe_price_id) {
                try {
                    $this->stripe->post("products/{$plan->stripe_product_id}", ['active' => false]);
                } catch (StripeException $e) {
                    if (! $e->isMissing()) {
                        throw $e;
                    }
                }
            }

            return;
        }
        $product = array_filter(['name' => config('app.name').' '.$plan->name, 'description' => $plan->tagline, 'metadata' => ['plan' => $plan->slug]]);
        $known = false;
        if ($plan->stripe_product_id) {
            try {
                $this->stripe->post("products/{$plan->stripe_product_id}", $product + ['active' => true]);
                $known = true;
            } catch (StripeException $e) {
                if (! $e->isMissing()) {
                    throw $e;
                }
            }
        }
        if (! $known) {
            $plan->forceFill(['stripe_product_id' => $this->stripe->post('products', $product)['id'], 'stripe_price_id' => null, 'stripe_price_cents' => null, 'stripe_gbp_price_id' => null, 'stripe_gbp_price_cents' => null])->save();
        }
        foreach (Currency::cases() as $in) {
            $this->price($plan, $in);
        }
    }

    /** One price for each currency, so that a subscription always says its own amount. */
    private function price(Plan $plan, Currency $in): void
    {
        [$id, $cents] = $in === Currency::Eur ? ['stripe_price_id', 'stripe_price_cents'] : ['stripe_gbp_price_id', 'stripe_gbp_price_cents'];
        $old = $plan->{$id};
        $wanted = $plan->priceIn($in);
        if ($old === null ? $wanted === null : $plan->{$cents} === $wanted) {
            return;
        }

        $new = $wanted === null ? null : $this->stripe->post('prices', [
            'product' => $plan->stripe_product_id,
            'currency' => $in->value,
            'unit_amount' => $wanted,
            'recurring' => ['interval' => 'month'],
            // Shown and agreed without VAT.
            'tax_behavior' => 'exclusive',
            'lookup_key' => 'plan_'.$plan->slug.($in === Currency::Eur ? '' : '_'.$in->value),
            'transfer_lookup_key' => true,
        ])['id'];
        $plan->forceFill([$id => $new, $cents => $wanted])->save();
        if ($old !== null) {
            $this->stripe->post("prices/{$old}", ['active' => false]);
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
            ->map(fn (Plan $p) => ['product' => $p->stripe_product_id, 'prices' => array_values(array_filter([$p->stripe_price_id, $p->stripe_gbp_price_id]))])->values()->all();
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
