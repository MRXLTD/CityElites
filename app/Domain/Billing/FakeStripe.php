<?php

namespace App\Domain\Billing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A Stripe account in the cache, for the sandbox and the tests: just enough of
 * each object, and whoever is sent to a page there has paid at once. Never on
 * the live site (STRIPE_FAKE).
 */
class FakeStripe extends Stripe
{
    private const STORE = 'fake-stripe';

    /** The next request fails with this. */
    public ?StripeException $refuse = null;

    /** @var list<array{string, string, array<string, mixed>}> what was asked, for the tests */
    public array $asked = [];

    public function isConnected(): bool
    {
        return true;
    }

    public function isLive(): bool
    {
        return false;
    }

    public function get(string $path, array $query = []): array
    {
        $this->note('get', $path, $query);
        if ($path === 'subscriptions') {
            return ['data' => array_values(array_filter($this->all(), fn (array $o) => $o['object'] === 'subscription' && $o['customer'] === $query['customer']))];
        }
        if ($path === 'invoice_payments') {
            $all = array_filter($this->all(), fn (array $o) => $o['object'] === 'invoice' && $o['status'] === 'paid' && (isset($query['invoice']) ? $o['id'] === $query['invoice'] : 'pi_'.$o['id'] === ($query['payment']['payment_intent'] ?? null)));

            return ['data' => array_values(array_map(fn (array $o) => ['object' => 'invoice_payment', 'invoice' => $o['id'], 'status' => 'paid', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_'.$o['id']]], $all))];
        }
        if ($path === 'charges') {
            $back = array_filter($this->all(), fn (array $o) => $o['object'] === 'refund');

            return ['data' => array_values(array_map(fn (string $intent) => ['object' => 'charge', 'payment_intent' => $intent, 'amount_refunded' => array_sum(array_column(array_filter($back, fn (array $o) => $o['payment_intent'] === $intent), 'amount'))], array_unique(array_column($back, 'payment_intent'))))];
        }
        if ($path === 'invoices') {
            return ['data' => array_values(array_filter($this->all(), fn (array $o) => $o['object'] === 'invoice' && $o['customer'] === $query['customer']))];
        }
        if (! str_contains($path, '/') || $path === 'billing_portal/configurations') {
            return ['data' => array_values(array_filter($this->all(), fn (array $o) => $o['object'] === Str::singular($path)))];
        }

        return $this->find($path);
    }

    public function post(string $path, array $data = []): array
    {
        $this->note('post', $path, $data);
        if (in_array($path, ['products', 'prices', 'customers', 'webhook_endpoints', 'billing_portal/configurations', 'coupons', 'refunds', 'invoices'], true)) {
            if (isset($data['id'], $this->all()[$data['id']])) {
                throw new StripeException('Coupon already exists.', 400, 'resource_already_exists');
            }
            return $this->put($data + ['id' => $data['id'] ?? $this->id($path), 'object' => Str::singular($path), 'secret' => 'whsec_'.Str::random(24)]);
        }
        if ($path === 'checkout/sessions') {
            return $this->pay($data);
        }
        if ($path === 'billing_portal/sessions') {
            $flow = $data['flow_data'] ?? null;
            if (($flow['type'] ?? null) === 'subscription_update_confirm') {
                $wants = $flow['subscription_update_confirm'];
                $this->put(['items' => $this->item($wants['items'][0]['price'])] + (isset($wants['discounts']) ? ['discounts' => $this->discounts($wants['discounts'])] : []) + $this->find("subscriptions/{$wants['subscription']}"));
            }

            return ['url' => $flow['after_completion']['redirect']['return_url'] ?? $data['return_url']];
        }
        if (preg_match('#^invoices/([^/]+)/(pay|void)$#', $path, $m)) {
            return $this->put(($m[2] === 'pay' ? ['status' => 'paid'] : ['status' => 'void']) + $this->find($m[1]));
        }
        if (str_ends_with($path, '/expire')) {
            throw new StripeException('Only open sessions can expire.', 400);
        }

        $thing = $this->find($path);
        if (isset($data['items'][0]['price'])) {
            $data['items'] = $this->item($data['items'][0]['price'], $thing['items']['data'][0]['current_period_end']);
        }
        if (isset($data['discounts'])) {
            $data['discounts'] = $data['discounts'] === '' ? [] : $this->discounts($data['discounts']);
        }
        if (isset($data['trial_end'])) {
            $data += ['status' => 'trialing'];
        }

        return $this->put($data + $thing);
    }

    public function delete(string $path, array $data = []): array
    {
        $this->note('delete', $path, $data);
        $thing = $this->find($path);
        if ($thing['object'] === 'subscription') {
            return $this->put(['status' => 'canceled', 'ended_at' => time()] + $thing);
        }
        Cache::forever(self::STORE, array_diff_key($this->all(), [$thing['id'] => true]));

        return ['id' => $thing['id'], 'deleted' => true];
    }

    /** What happened there without us, for a test: a payment that failed, a month that passed. @param array<string, mixed> $changes */
    public function happens(string $subscription, array $changes): void
    {
        $this->put($changes + $this->find("subscriptions/{$subscription}"));
    }

    /** @param array<string, mixed> $data */
    private function pay(array $data): array
    {
        $trial = $data['subscription_data']['trial_end'] ?? null;
        $this->put([
            'id' => $this->id('subscriptions'), 'object' => 'subscription', 'customer' => $data['customer'], 'livemode' => false,
            'status' => $trial ? 'trialing' : 'active', 'trial_end' => $trial, 'cancel_at_period_end' => false, 'cancel_at' => null, 'ended_at' => null,
            'items' => $this->item($data['line_items'][0]['price'], $trial), 'discounts' => $this->discounts($data['discounts'] ?? []),
            'default_payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030]],
        ]);
        $id = $this->id('checkout/sessions');

        return $this->put(['id' => $id, 'object' => 'checkout.session', 'customer' => $data['customer'], 'status' => 'complete', 'url' => str_replace('{CHECKOUT_SESSION_ID}', $id, $data['success_url'])]);
    }

    /** @param list<array{coupon: string}> $of @return list<array<string, mixed>> */
    private function discounts(array $of): array
    {
        return array_map(function (array $d) {
            $coupon = $this->find("coupons/{$d['coupon']}");

            return ['id' => 'di_1', 'object' => 'discount', 'source' => ['type' => 'coupon', 'coupon' => $coupon], 'end' => isset($coupon['duration_in_months']) ? now()->addMonthsNoOverflow($coupon['duration_in_months'])->timestamp : null];
        }, $of);
    }

    /** @return array{data: list<array<string, mixed>>} */
    private function item(string $price, ?int $periodEnd = null): array
    {
        $months = ($this->find("prices/{$price}")['recurring']['interval'] ?? 'month') === 'year' ? 12 : 1;

        return ['data' => [['id' => 'si_1', 'price' => $this->find("prices/{$price}"), 'current_period_end' => $periodEnd ?? now()->addMonthsNoOverflow($months)->timestamp]]];
    }

    private function id(string $path): string
    {
        return ['products' => 'prod_', 'prices' => 'price_', 'customers' => 'cus_', 'subscriptions' => 'sub_', 'checkout/sessions' => 'cs_test_', 'webhook_endpoints' => 'we_', 'billing_portal/configurations' => 'bpc_', 'refunds' => 're_', 'invoices' => 'in_'][$path].Str::random(14);
    }

    /** @param array<string, mixed> $thing @return array<string, mixed> */
    private function put(array $thing): array
    {
        Cache::forever(self::STORE, [$thing['id'] => $thing] + $this->all());

        return $thing;
    }

    /** @return array<string, mixed> */
    private function find(string $path): array
    {
        return $this->all()[Str::afterLast($path, '/')] ?? throw new StripeException('No such object.', 404, 'resource_missing');
    }

    /** @return array<string, array<string, mixed>> */
    private function all(): array
    {
        return (array) Cache::get(self::STORE, []);
    }

    /** @param array<string, mixed> $data */
    private function note(string $verb, string $path, array $data): void
    {
        $this->asked[] = [$verb, $path, $data];
        if ($e = $this->refuse) {
            $this->refuse = null;
            throw $e;
        }
    }
}
