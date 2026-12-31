<?php

namespace App\Domain\Billing;

use App\Models\AppNotification;
use App\Models\BrandProfile;
use Illuminate\Support\Carbon;

/**
 * What our team does to a brand's subscription and payments (user decision
 * 2026-12-30): everything at Stripe, from the admin. Unlike a brand, an admin
 * hears what Stripe says, so its refusals (StripeException) come through.
 */
class BillingDesk
{
    /** No more than Stripe gives in one answer. */
    private const LATEST = 40;

    public function __construct(private readonly Stripe $stripe, private readonly Billing $billing, private readonly Discounts $discounts) {}

    /**
     * Another plan, or the other way of paying. `$now`: the difference is
     * charged to their card at once, or comes back as a credit; else the new
     * price counts from the next payment. A year is always paid at once, and
     * months after a year begin when it is over.
     */
    public function change(BrandProfile $brand, Plan $plan, Period $by, bool $now): Subscription
    {
        $has = $this->running($brand);
        $in = $has->in();
        if ($plan->stripePrice($in, $by) === null) {
            throw new StripeException("{$plan->name} has no price ".($by === Period::Year ? 'by the year' : 'by the month').' in '.$in->value.'.', 0);
        }
        if ($plan->id === $has->plan_id && $by === $has->by() && $has->next_plan_id === null) {
            throw new StripeException("{$brand->business_name} has {$plan->name} already.", 0);
        }
        if ($has->by() === Period::Year && $by === Period::Month && $has->status === 'active') {
            // Stripe would begin the month at once: it waits here (PlanSweep) until the year is over.
            $has->forceFill(['next_plan_id' => $plan->id])->save();
            $this->tell($brand, "Your plan changes to {$plan->name}", 'By the month, once your paid year is over on '.$has->renews_at?->format('d.m.Y').'. Our team set this up with you.');

            return $has->load('next');
        }

        $was = $has->plan;
        $until = $has->renews_at;
        $cheaper = (int) $plan->priceIn($in, $by) < (int) $has->price_cents;
        $atOnce = $has->status !== 'trialing' && ($now || $by !== $has->by());
        $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", [
            'items' => [['id' => $has->stripe_item_id, 'price' => $plan->stripePrice($in, $by), 'quantity' => 1]],
            'cancel_at_period_end' => false,
            'proration_behavior' => $atOnce ? 'always_invoice' : 'none',
            // A card that is refused changes nothing.
            'payment_behavior' => $atOnce ? 'error_if_incomplete' : null,
        ]);
        $has->forceFill(['next_plan_id' => null])->save();
        PlanGrant::query()->where('brand_profile_id', $brand->id)->where('reason', 'paid')->where('ends_at', '>', now())->delete();
        if ($cheaper && ! $atOnce && $has->status === 'active' && $was && $until?->isFuture()) {
            // They keep what they have paid for.
            PlanGrant::query()->create(['brand_profile_id' => $brand->id, 'plan_id' => $was->id, 'reason' => 'paid', 'starts_at' => now(), 'ends_at' => $until]);
        }
        $fresh = $this->billing->sync($brand) ?? $has;
        $this->tell($brand, "Your plan is {$plan->name}", 'Our team set this up with you. It’s '.$in->money((int) $fresh->price_cents).' '.$by->words().', without VAT.');

        return $fresh;
    }

    /** One of ours on a running subscription, from its next payment on, whoever it is offered to. */
    public function discount(BrandProfile $brand, Discount $discount): Subscription
    {
        $has = $this->running($brand);
        if ($has->by() === Period::Year) {
            throw new StripeException('Discounts are for monthly payments; a year has a saving of its own.', 0);
        }
        if (! $has->plan || ! $discount->covers($has->plan, $has->in())) {
            throw new StripeException("{$discount->name} isn’t for the plan this brand has.", 0);
        }
        $this->discounts->put($has, $discount);
        $fresh = $this->billing->sync($brand) ?? $has;
        $this->tell($brand, $discount->off($has->in())." off {$has->plan->name}", "{$discount->name}, from your next payment on.");

        return $fresh;
    }

    /** From the next payment on they pay the whole price. */
    public function withoutDiscount(BrandProfile $brand): void
    {
        $has = $this->running($brand);
        $this->stripe->post("subscriptions/{$has->stripe_subscription_id}", ['discounts' => '']);
        $this->billing->sync($brand);
    }

    /** What Stripe has about this brand, once more: its subscription, and its latest invoices with what went back. */
    public function read(BrandProfile $brand): int
    {
        $has = $this->billing->sync($brand);
        if (! $has?->stripe_customer_id) {
            return 0;
        }
        $all = $this->stripe->get('invoices', ['customer' => $has->stripe_customer_id, 'limit' => self::LATEST])['data'] ?? [];
        // The start of free time is an invoice too, of nothing; a draft is none yet.
        $real = array_filter($all, fn (array $i) => (int) ($i['total'] ?? 0) > 0 && ($i['status'] ?? '') !== 'draft');
        $back = [];
        foreach ($this->stripe->get('charges', ['customer' => $has->stripe_customer_id, 'limit' => 100])['data'] ?? [] as $charge) {
            $back[(string) ($charge['payment_intent'] ?? '')] = (int) ($charge['amount_refunded'] ?? 0);
        }
        foreach ($real as $invoice) {
            $kept = $this->billing->keep($brand, $invoice);
            if (array_sum($back) > 0 && $kept->status === 'paid' && $intent = $this->payment($kept)) {
                $kept->forceFill(['refunded_cents' => $back[$intent] ?? 0])->save();
            }
        }

        return count($real);
    }

    /** Money back to the card they paid with, all of it or a part. */
    public function refund(Invoice $invoice, int $cents): Invoice
    {
        if ($invoice->status !== 'paid' || $cents < 1 || $cents > $invoice->left()) {
            throw new StripeException('No more than '.$invoice->money($invoice->left()).' can go back.', 0);
        }
        $intent = $this->payment($invoice) ?? throw new StripeException('This invoice was not paid by card, so the money has to go back another way.', 0);
        $this->stripe->post('refunds', ['payment_intent' => $intent, 'amount' => $cents, 'reason' => 'requested_by_customer', 'metadata' => ['invoice' => (string) $invoice->number]]);
        // Stripe's own word may be here already (`refunded`): the same sum, not once more.
        $invoice->forceFill(['refunded_cents' => $invoice->refunded_cents + $cents])->save();
        $this->tell($invoice->brand, $invoice->money($cents).' is on its way back to you', 'For invoice '.$invoice->number.'. It takes five to ten days until your bank shows it.');

        return $invoice;
    }

    /** Their card once more, now instead of when Stripe would. */
    public function retry(Invoice $invoice): Invoice
    {
        $this->requireOpen($invoice);
        $paid = $this->stripe->post("invoices/{$invoice->stripe_invoice_id}/pay");
        $this->billing->sync($invoice->brand);

        return $this->billing->keep($invoice->brand, $paid);
    }

    /** Nobody has to pay it any more. It can't be undone. */
    public function void(Invoice $invoice): Invoice
    {
        $this->requireOpen($invoice);
        $gone = $this->stripe->post("invoices/{$invoice->stripe_invoice_id}/void");
        $this->billing->sync($invoice->brand);

        return $this->billing->keep($invoice->brand, $gone);
    }

    /** Stripe says a refund was made, from here or there: what is back in all. @param array<string, mixed> $charge */
    public function refunded(array $charge): void
    {
        if (! isset($charge['payment_intent'])) {
            return;
        }
        $paid = $this->stripe->get('invoice_payments', ['payment' => ['type' => 'payment_intent', 'payment_intent' => $charge['payment_intent']], 'limit' => 1])['data'][0] ?? null;
        if ($id = $paid['invoice'] ?? null) {
            Invoice::query()->where('stripe_invoice_id', is_array($id) ? $id['id'] : $id)->update(['refunded_cents' => (int) ($charge['amount_refunded'] ?? 0)]);
        }
    }

    /** What it was paid with at Stripe. */
    private function payment(Invoice $invoice): ?string
    {
        $paid = $this->stripe->get('invoice_payments', ['invoice' => $invoice->stripe_invoice_id, 'status' => 'paid', 'limit' => 1])['data'][0]['payment'] ?? null;
        $intent = $paid['payment_intent'] ?? null;

        return is_array($intent) ? $intent['id'] : $intent;
    }

    private function requireOpen(Invoice $invoice): void
    {
        if (! in_array($invoice->status, ['open', 'uncollectible'], true)) {
            throw new StripeException('This invoice isn’t waiting for a payment.', 0);
        }
    }

    private function running(BrandProfile $brand): Subscription
    {
        $has = Plans::subscription($brand);

        return $has?->isRunning() ? $has : throw new StripeException("{$brand->business_name} has no subscription.", 0);
    }

    private function tell(BrandProfile $brand, string $title, string $body): void
    {
        AppNotification::send($brand->user, 'plan_gift', $title, $body, '/settings/plan');
    }
}
