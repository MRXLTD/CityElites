<?php

namespace App\Domain\Billing;

use App\Domain\Notices\Outbox;
use App\Domain\Team\Team;
use App\Mail\PlanMail;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Support\Options;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A brand's subscription. Stripe holds the truth: after every change, and for
 * every event it sends, the subscription is read there again and written down
 * here (`sync`), so the order in which events arrive doesn't matter.
 *
 * Paying for the first time and for a dearer plan happens on Stripe's pages
 * (the bank may want a word). A cheaper plan starts when the paid month is over,
 * and so does having none.
 */
class Billing
{
    /** So long before a paid year ends, what follows it is told to Stripe. */
    public const YEAR_ENDS_DAYS = 5;

    public function __construct(private readonly Stripe $stripe, private readonly Discounts $discounts) {}

    /** Whether a plan can be paid for at all. */
    public function isOpen(): bool
    {
        return $this->stripe->isConnected() && Options::get('stripe.connected_at') !== null;
    }

    /** The page where they pay. Free time they have comes first: nothing is charged before it is over. */
    public function checkout(BrandProfile $brand, Plan $plan, ?Currency $in = null, Period $by = Period::Month): string
    {
        // Chosen with the first paid plan; Stripe holds a customer to it as well.
        $in = Plans::currencyOf($brand) ?? $in ?? Currency::Eur;
        $this->requireOpen($plan, $in, $by);
        $has = Plans::subscription($brand);
        if ($has?->isRunning()) {
            throw PlanException::alreadySubscribed();
        }

        return $this->ask(function () use ($brand, $plan, $in, $by) {
            $subscription = $this->customer($brand);
            // One page at a time, or two tabs would mean two subscriptions.
            if ($subscription->checkout_id) {
                try {
                    $this->stripe->post("checkout/sessions/{$subscription->checkout_id}/expire");
                } catch (StripeException) {
                    // Paid, over or gone already.
                }
            }
            $code = (string) $brand->user->code;
            $first = $this->firstCharge($brand, $plan);
            // They are off a month's price; a year has a saving of its own.
            $discount = $by === Period::Year ? null : Discounts::forBrand($brand, $plan, $in);
            $session = $this->stripe->post('checkout/sessions', [
                'mode' => 'subscription',
                'customer' => $subscription->stripe_customer_id,
                'client_reference_id' => $code,
                'line_items' => [['price' => $plan->stripePrice($in, $by), 'quantity' => 1]],
                'success_url' => self::page().'?paid={CHECKOUT_SESSION_ID}',
                'cancel_url' => self::page(),
                'locale' => 'en',
                // Or Stripe offers a currency of its own there, converted for a fee.
                'adaptive_pricing' => ['enabled' => false],
                'billing_address_collection' => 'required',
                'tax_id_collection' => ['enabled' => true],
                'customer_update' => ['name' => 'auto', 'address' => 'auto'],
                'automatic_tax' => ['enabled' => (bool) config('services.stripe.tax')],
                ...($discount === null ? [] : [
                    'discounts' => [['coupon' => $this->discounts->coupon($discount, $discount->lasts($first ?? now()), $in)]],
                    'custom_text' => ['submit' => ['message' => self::agreed($plan, $discount, $first ?? now(), $in)]],
                ]),
                'subscription_data' => array_filter(['metadata' => ['brand' => $code], 'trial_end' => $first?->timestamp]),
                'metadata' => ['brand' => $code],
            ]);
            $subscription->forceFill(['checkout_id' => $session['id']])->save();

            return (string) $session['url'];
        });
    }

    /** What they agree to, in full: Stripe only says for how many months the discount is, free ones included. */
    private static function agreed(Plan $plan, Discount $discount, Carbon $first, Currency $in): string
    {
        $full = (int) $plan->priceIn($in);
        $price = w('{money} a month from {date}', ['money' => $in->money($discount->price($full, $in)), 'date' => $first->format('d.m.Y')]);

        return $discount->months === null ? w('{price}, without VAT.', ['price' => $price]) : w('{price}. From {date} it’s {money} a month. Prices are without VAT.', ['price' => $price, 'date' => $first->copy()->addMonthsNoOverflow($discount->months)->format('d.m.Y'), 'money' => $in->money($full)]);
    }

    /** When the first month is paid: after the free time. Stripe wants at least two days' notice. */
    public function firstCharge(BrandProfile $brand, Plan $plan): ?Carbon
    {
        $free = Plans::freeUntil($brand, $plan);

        return $free?->max(now()->addHours(49));
    }

    /** Back from a page of Stripe's, with its id after paying. The event may not be here yet, so we ask. */
    public function returned(BrandProfile $brand, ?string $sessionId = null): void
    {
        $this->ask(function () use ($brand, $sessionId) {
            $session = $sessionId === null ? null : $this->stripe->get('checkout/sessions/'.rawurlencode($sessionId));
            if ($session === null || ($session['customer'] ?? null) === Plans::subscription($brand)?->stripe_customer_id) {
                $this->sync($brand);
            }
        });
    }

    /**
     * Another plan, or the same one paid by the year instead of the month. A
     * dearer one, and a year, are confirmed on Stripe's page, which shows what
     * is left to pay: its address is the answer. A cheaper one is agreed at once
     * and starts after what is paid; null then. Without `$by` it stays as it is paid.
     */
    public function change(BrandProfile $brand, Plan $plan, ?Period $by = null): ?string
    {
        $has = $this->running($brand);
        $in = $has->in();
        $by ??= $has->by();
        $this->requireOpen($plan, $in, $by);
        $costs = (int) $plan->priceIn($in, $by);
        $shorter = $has->by() === Period::Year && $by === Period::Month;
        // Out of a paid year into months: Stripe would begin the month at once, so it waits here (PlanSweep) until the year is over.
        if ($shorter && $has->status !== 'trialing' && $has->plan && $plan->price_cents <= $has->plan->price_cents) {
            $this->ask(fn () => $has->isEnding() ? $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", ['cancel_at_period_end' => false]) : null);
            $has->forceFill(['next_plan_id' => $plan->id])->save();
            $this->ask(fn () => $this->sync($brand));

            return null;
        }
        $has->forceFill(['next_plan_id' => null])->save();
        // It stays as it is after all: only what was to come is taken back.
        if ($plan->id === $has->plan_id && $by === $has->by()) {
            if ($has->isEnding()) {
                $this->resume($brand);
            }

            return null;
        }
        $dearer = $by === $has->by() ? $costs > (int) $has->price_cents : ! $shorter || $plan->price_cents > (int) $has->plan?->price_cents;

        return $this->ask(function () use ($brand, $plan, $has, $in, $by, $costs, $dearer) {
            // One they have and that is for this plan too goes on by itself.
            $discount = $by === Period::Year ? null : Discounts::forBrand($brand, $plan, $in);
            $new = $discount !== null && ! ($has->hasSale() && $discount->id === $has->discount_id) ? $discount : null;
            // Paid for already, and only given back for later: nothing more to pay.
            $kept = PlanGrant::query()->where('brand_profile_id', $brand->id)->where('reason', 'paid')->where('plan_id', $plan->id)->where('ends_at', '>', now())->first();
            if ($dearer && $has->status !== 'trialing' && ($kept === null || $by !== $has->by())) {
                return $this->portal($brand, [
                    'type' => 'subscription_update_confirm',
                    'subscription_update_confirm' => ['subscription' => $has->stripe_subscription_id, 'items' => [['id' => $has->stripe_item_id, 'price' => $plan->stripePrice($in, $by), 'quantity' => 1]],
                        ...($new === null ? [] : ['discounts' => [['coupon' => $this->discounts->coupon($new, $new->lasts(now()), $in)]]])],
                    'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => self::page().'?changed=plan']],
                ], 'stripe.portal_change');
            }

            $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", [
                'items' => [['id' => $has->stripe_item_id, 'price' => $plan->stripePrice($in, $by)]],
                'proration_behavior' => 'none',
                'cancel_at_period_end' => false,
                ...($new === null ? [] : ['discounts' => [['coupon' => $this->discounts->coupon($new, $new->lasts($has->renews_at ?? now()), $in)]]]),
            ]);
            if ($kept !== null) {
                $kept->delete();
            } elseif ($costs < (int) $has->price_cents && $has->status !== 'trialing' && $has->plan && $has->renews_at?->isFuture()) {
                PlanGrant::query()->create(['brand_profile_id' => $brand->id, 'plan_id' => $has->plan_id, 'reason' => 'paid', 'starts_at' => now(), 'ends_at' => $has->renews_at]);
            }
            $this->sync($brand);

            return null;
        });
    }

    /** Nothing more is charged; the plan stays until the paid (or free) time is over. */
    public function cancel(BrandProfile $brand): void
    {
        $has = $this->running($brand);
        $this->ask(function () use ($brand, $has) {
            $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", ['cancel_at_period_end' => true]);
            $has->forceFill(['next_plan_id' => null])->save();
            $this->sync($brand);
        });
    }

    /** They stay after all. */
    public function resume(BrandProfile $brand): void
    {
        $has = $this->running($brand);
        $this->ask(function () use ($brand, $has) {
            $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", ['cancel_at_period_end' => false]);
            $this->sync($brand);
        });
    }

    /** At once: the brand goes, or our team ends it. */
    public function end(BrandProfile $brand): void
    {
        $has = Plans::subscription($brand);
        if (! $has?->isRunning()) {
            return;
        }
        $this->ask(function () use ($brand, $has) {
            try {
                $this->stripe->delete("subscriptions/{$has->stripe_subscription_id}");
            } catch (StripeException $e) {
                if (! $e->isMissing()) {
                    throw $e;
                }
            }
            $this->sync($brand);
        });
    }

    /** Stripe's page for the card, the billing details and every invoice. */
    public function details(BrandProfile $brand, bool $card = false): string
    {
        if (! Plans::subscription($brand)?->stripe_customer_id) {
            throw PlanException::noSubscription();
        }

        return $this->ask(fn () => $this->portal($brand, $card ? [
            'type' => 'payment_method_update',
            'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => self::page().'?changed=1']],
        ] : null, 'stripe.portal'));
    }

    /** Free months for a brand: one that pays keeps its plan and pays later, any other gets the plan of the gift. */
    public function giveMonths(BrandProfile $brand, Plan $plan, int $months, string $reason, ?int $by = null, ?string $note = null, ?int $fromBrandId = null): PlanGrant
    {
        $has = Plans::subscription($brand);
        if (! $has?->counts() || $has->status === 'past_due' || ! $has->plan || ! $has->renews_at?->isFuture()) {
            return Plans::grant($brand, $plan, $months, $reason, $by, $note, $fromBrandId);
        }

        return $this->ask(function () use ($brand, $has, $months, $reason, $by, $note, $fromBrandId) {
            $from = $has->renews_at;
            // A paid year isn't turned into free time before it is nearly over: a dearer plan would cost nothing until then (PlanSweep).
            if ($has->by() === Period::Year && $has->status === 'active' && $from->gt(now()->addDays(self::YEAR_ENDS_DAYS))) {
                $from = $from->copy()->addMonthsNoOverflow($has->free_months);
                $has->increment('free_months', $months);

                return Plans::grant($brand, $has->plan, $months, $reason, $by, $note, $fromBrandId, $from);
            }
            // Payments that wait take their discount along.
            $left = $has->hasSale() && $has->sale_until && $has->discount ? max(1, (int) round($from->diffInMonths($has->sale_until))) : null;
            $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", ['trial_end' => $from->copy()->addMonthsNoOverflow($months)->timestamp, 'proration_behavior' => 'none']);
            if ($left !== null) {
                $this->discounts->put($has, $has->discount, $left, $from->copy()->addMonthsNoOverflow($months));
            }
            $this->sync($brand);

            return Plans::grant($brand, $has->plan, $months, $reason, $by, $note, $fromBrandId, $from);
        });
    }

    /** A paid year is nearly over: the months that follow it, and free ones before them. */
    public function afterYear(Subscription $has): void
    {
        $this->ask(function () use ($has) {
            $from = $has->renews_at;
            $next = $has->next;
            $monthly = $next?->canBeBought($has->in());
            $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", array_filter([
                'items' => $monthly ? [['id' => $has->stripe_item_id, 'price' => $next->stripePrice($has->in())]] : null,
                // Nothing before the year is over.
                'trial_end' => $from->copy()->addMonthsNoOverflow($has->free_months)->timestamp,
                'proration_behavior' => 'none',
            ]));
            // Until then they keep what they have paid for.
            if ($monthly && $has->plan && $next->price_cents < $has->plan->price_cents) {
                PlanGrant::query()->create(['brand_profile_id' => $has->brand_profile_id, 'plan_id' => $has->plan_id, 'reason' => 'paid', 'starts_at' => now(), 'ends_at' => $from]);
            }
            $has->forceFill(['next_plan_id' => null, 'free_months' => 0])->save();
            $this->sync($has->brand);
        });
    }

    /** What Stripe says about this brand's subscription, written down. */
    public function sync(BrandProfile $brand): ?Subscription
    {
        $row = Plans::subscription($brand);
        if (! $row?->stripe_customer_id) {
            return $row;
        }
        $all = $this->stripe->get('subscriptions', ['customer' => $row->stripe_customer_id, 'status' => 'all', 'limit' => 20, 'expand' => ['data.discounts.source.coupon', 'data.default_payment_method', 'data.customer.invoice_settings.default_payment_method']])['data'] ?? [];
        $price = fn (array $s) => (int) ($s['items']['data'][0]['price']['unit_amount'] ?? 0);
        $going = array_values(array_filter($all, fn (array $s) => in_array($s['status'], ['active', 'trialing', 'past_due', 'unpaid', 'paused'], true)));
        if (count($going) > 1) {
            report(new StripeException("{$brand->business_name} has ".count($going).' subscriptions at Stripe (customer '.$row->stripe_customer_id.'): end all but one there.', 0));
        }
        usort($going, fn (array $a, array $b) => $price($b) <=> $price($a));
        $s = $going[0] ?? $all[0] ?? null;
        if ($s === null) {
            $row->forceFill(['synced_at' => now()])->save();

            return $row;
        }

        $item = $s['items']['data'][0] ?? [];
        $time = fn (mixed $at) => $at ? Carbon::createFromTimestamp((int) $at) : null;
        $periodEnd = $time($item['current_period_end'] ?? $s['current_period_end'] ?? null);
        $method = is_array($s['default_payment_method'] ?? null) ? $s['default_payment_method'] : ($s['customer']['invoice_settings']['default_payment_method'] ?? null);
        $product = $item['price']['product'] ?? null;
        $product = is_array($product) ? $product['id'] : $product;
        $plan = $product === null ? null : Plan::query()->where('stripe_product_id', $product)->orWhere('stripe_year_product_id', $product)->first();
        $by = Period::tryFrom((string) ($item['price']['recurring']['interval'] ?? 'month')) ?? Period::Month;
        $next = $s['status'] === 'trialing' ? $time($s['trial_end'] ?? null) ?? $periodEnd : $periodEnd;
        $in = Currency::of($item['price']['currency'] ?? $s['currency'] ?? null);
        // A coupon for months stays on it, but counts for nothing while a year is paid.
        $sale = $by === Period::Year ? null : $this->sale($s, $plan, $price($s), $next, $in);
        $over = ! in_array($s['status'], ['active', 'trialing', 'past_due', 'unpaid', 'paused'], true);
        $row->forceFill([
            'plan_id' => $plan->id ?? $row->plan_id,
            'live' => (bool) ($s['livemode'] ?? false),
            'stripe_subscription_id' => $s['id'],
            'stripe_item_id' => $item['id'] ?? null,
            'checkout_id' => null,
            'status' => $s['status'],
            'price_cents' => $price($s),
            'currency' => $in->value,
            'period' => $by->value,
            ...($by === Period::Month || $over ? ['next_plan_id' => null, 'free_months' => 0] : []),
            'discount_id' => $sale['discount']->id ?? null,
            'sale_cents' => $sale['cents'] ?? null,
            'sale_until' => $sale['until'] ?? null,
            // While nothing is charged yet, the first payment is due when that time is over.
            'renews_at' => $next,
            'ends_at' => $time($s['ended_at'] ?? null) ?? $time($s['cancel_at'] ?? null) ?? (($s['cancel_at_period_end'] ?? false) ? $periodEnd : null),
            'past_due_since' => $s['status'] === 'past_due' ? ($row->past_due_since ?? now()) : null,
            'card_brand' => is_array($method) ? ($method['card']['brand'] ?? $method['type'] ?? null) : null,
            'card_last4' => is_array($method) ? ($method['card']['last4'] ?? $method['sepa_debit']['last4'] ?? null) : null,
            'synced_at' => now(),
        ])->save();
        if ($row->isRunning() && ! $row->isEnding()) {
            // They pay from now on: what our team chose for them until then is free time like any other.
            PlanGrant::query()->where('brand_profile_id', $brand->id)->where('reason', 'set')->where('ends_at', '>', now())->update(['reason' => 'gift']);
        }
        if (isset($sale['discount'])) {
            Discounts::used($sale['discount'], $brand);
        }

        return $row->load('plan', 'discount');
    }

    /**
     * The discount on a subscription: ours, or one put on by hand at Stripe.
     *
     * @param  array<string, mixed>  $s
     * @return array{discount: Discount|null, cents: int, until: Carbon|null}|null
     */
    private function sale(array $s, ?Plan $plan, int $price, ?Carbon $next, Currency $in): ?array
    {
        $on = $s['discounts'][0] ?? null;
        $coupon = is_array($on) ? ($on['source']['coupon'] ?? $on['coupon'] ?? null) : null;
        if (! is_array($coupon)) {
            return null;
        }
        $discount = Discount::query()->where('code', Str::before((string) $coupon['id'], '-'))->first();
        if ($discount !== null && $plan !== null && ! $discount->covers($plan, $in)) {
            return null;
        }
        $cents = max(0, isset($coupon['percent_off']) ? $price - (int) round($price * $coupon['percent_off'] / 100) : $price - (int) ($coupon['amount_off'] ?? 0));
        if (! isset($on['end']) || $next === null) {
            return ['discount' => $discount, 'cents' => $cents, 'until' => null];
        }
        // The first payment after its end is the first one in full.
        for ($n = 0; $next->copy()->addMonthsNoOverflow($n)->timestamp < $on['end']; $n++);

        return $n === 0 ? null : ['discount' => $discount, 'cents' => $cents, 'until' => $next->copy()->addMonthsNoOverflow($n)];
    }

    // ---- what Stripe tells us ----------------------------------------

    /** One event. Those about nobody we know, or from another mode, are none of our business. @param array<string, mixed> $event */
    public function handle(array $event): void
    {
        $object = $event['data']['object'] ?? [];
        $customer = is_array($object['customer'] ?? null) ? $object['customer']['id'] : ($object['customer'] ?? null);
        $row = $customer ? Subscription::query()->with('brand.user')->where('stripe_customer_id', $customer)->first() : null;
        if (! $row?->brand || (bool) ($event['livemode'] ?? false) !== $this->stripe->isLive()) {
            return;
        }

        DB::transaction(function () use ($event, $object, $row) {
            // The same event twice, even at the same moment, is one.
            if (DB::table('stripe_events')->insertOrIgnore(['id' => $event['id'], 'type' => $event['type'], 'created_at' => now()]) === 0) {
                return;
            }
            $before = $row->counts();
            $now = $this->sync($row->brand);
            match ($event['type']) {
                'invoice.paid' => $this->paid($row->brand, $object),
                'invoice.payment_failed', 'invoice.payment_action_required' => $this->failed($row->brand, $object),
                'invoice.voided', 'invoice.marked_uncollectible' => $this->keep($row->brand, $object),
                'charge.refunded' => app(BillingDesk::class)->refunded($object),
                default => null,
            };
            if ($before && ! $now?->counts()) {
                $this->over($row->brand);
            }
        });
    }

    /** @param array<string, mixed> $invoice */
    private function paid(BrandProfile $brand, array $invoice): void
    {
        // The start of free time is an invoice too, of nothing.
        if ((int) ($invoice['total'] ?? 0) <= 0) {
            return;
        }
        $kept = $this->keep($brand, $invoice);
        if ($kept->emailed_at === null) {
            $kept->forceFill(['emailed_at' => now()])->save();
            Outbox::to($this->address($brand, $invoice), PlanMail::invoice($brand, $kept));
        }
        app(Referrals::class)->firstPayment($brand);
    }

    /** @param array<string, mixed> $invoice */
    private function failed(BrandProfile $brand, array $invoice): void
    {
        $kept = $this->keep($brand, $invoice);
        AppNotification::send($brand->user, 'plan_payment', w('A payment didn’t go through'), w('Look at the card your plan is paid with.'), '/settings/plan');
        Outbox::to($this->address($brand, $invoice), PlanMail::failed($brand, $kept));
    }

    private function over(BrandProfile $brand): void
    {
        $now = Plans::of($brand)->plan;
        AppNotification::send($brand->user, 'plan_ended', $now->isNone() ? w('Your plan is over') : w('You’re on {now} now', ['now' => $now->name]), w('Your subscription is over. Confirmed bookings stay as they are.'), '/settings/plan');
    }

    /** @param array<string, mixed> $invoice */
    public function keep(BrandProfile $brand, array $invoice): Invoice
    {
        return Invoice::query()->updateOrCreate(['stripe_invoice_id' => $invoice['id']], [
            'brand_profile_id' => $brand->id,
            'number' => $invoice['number'] ?? null,
            'status' => (string) ($invoice['status'] ?? 'open'),
            'total_cents' => (int) ($invoice['total'] ?? 0),
            'currency' => (string) ($invoice['currency'] ?? 'eur'),
            'page_url' => $invoice['hosted_invoice_url'] ?? null,
            'pdf_url' => $invoice['invoice_pdf'] ?? null,
            'issued_at' => Carbon::createFromTimestamp((int) ($invoice['created'] ?? time())),
        ]);
    }

    /** Where invoices go: the address on Stripe's page, which the brand can change there. @param array<string, mixed> $invoice */
    private function address(BrandProfile $brand, array $invoice): string
    {
        return (string) ($invoice['customer_email'] ?? Team::main($brand)?->mailbox()?->email);
    }

    // ---- helpers -----------------------------------------------------

    private static function page(): string
    {
        return rtrim((string) config('app.url'), '/').'/settings/plan';
    }

    private function requireOpen(Plan $plan, Currency $in, Period $by): void
    {
        if (! $this->isOpen()) {
            throw PlanException::notOpen();
        }
        if (! $plan->canBeBought($in, $by)) {
            throw PlanException::notOffered();
        }
    }

    private function running(BrandProfile $brand): Subscription
    {
        $has = Plans::subscription($brand);

        return $has?->isRunning() ? $has : throw PlanException::noSubscription();
    }

    /** The brand as a customer of Stripe's: made once, before it pays for the first time. */
    private function customer(BrandProfile $brand): Subscription
    {
        $has = Plans::subscription($brand);
        if ($has?->stripe_customer_id) {
            return $has;
        }
        $customer = $this->stripe->post('customers', [
            'name' => $brand->business_name,
            'email' => Team::main($brand)?->mailbox()?->email,
            'preferred_locales' => ['en'],
            'metadata' => ['brand' => (string) $brand->user->code],
        ]);

        return Subscription::query()->create(['brand_profile_id' => $brand->id, 'stripe_customer_id' => $customer['id'], 'live' => $this->stripe->isLive()]);
    }

    /** @param array<string, mixed>|null $flow */
    private function portal(BrandProfile $brand, ?array $flow, string $configuration): string
    {
        return (string) $this->stripe->post('billing_portal/sessions', array_filter([
            'customer' => Plans::subscription($brand)?->stripe_customer_id,
            'configuration' => Options::get($configuration),
            'return_url' => self::page(),
            'locale' => 'en',
            'flow_data' => $flow,
        ]))['url'];
    }

    /**
     * What Stripe refuses is ours to look into: the brand hears that it didn't work.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private function ask(Closure $do): mixed
    {
        try {
            return $do();
        } catch (StripeException $e) {
            report($e);
            throw PlanException::provider();
        }
    }
}
