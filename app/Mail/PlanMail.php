<?php

namespace App\Mail;

use App\Domain\Billing\Currency;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Models\BrandProfile;
use App\Mail\Concerns\InTheirLanguage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/** About a brand's plan: an invoice, a payment that failed, free months that end, and what comes after. */
class PlanMail extends Mailable
{
    use InTheirLanguage;

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts
     * @param  array{label: string, url: string}  $action
     */
    private function __construct(public string $heading, public array $lines, public array $facts, public array $action, public string $why) {}

    public static function invoice(BrandProfile $brand, Invoice $invoice): self
    {
        return new self($invoice->number ? w('Your invoice {number}', ['number' => $invoice->number]) : w('Your invoice'), [
            w('Thank you. This is the invoice for the plan of {brand}. It’s paid, so there’s nothing left to do.', ['brand' => $brand->business_name]),
        ], [
            'Amount' => Plan::money($invoice->total_cents, Currency::of($invoice->currency)),
            'Date' => $invoice->issued_at->format('d.m.Y'),
        ], ['label' => w('See the invoice'), 'url' => (string) ($invoice->page_url ?: self::page())], w('You get this because invoices of {brand} go to this address. Change it under Your plan, Card and billing.', ['brand' => $brand->business_name]));
    }

    public static function failed(BrandProfile $brand, Invoice $invoice): self
    {
        return new self(w('A payment didn’t go through'), [
            w('We couldn’t collect {money} for the plan of {brand}.', ['money' => Plan::money($invoice->total_cents, Currency::of($invoice->currency)), 'brand' => $brand->business_name]),
            w('Nothing changes for now: we try again over the next days. Please check that the card is still valid, or add another one.'),
        ], [], ['label' => w('Look at your plan'), 'url' => self::page()], self::because($brand));
    }

    /** Two weeks before free months are over. */
    public static function ending(BrandProfile $brand, Plan $plan, Carbon $until, Plan $then): self
    {
        $day = $until->format('d.m.Y');

        return new self(w('Your free time on {plan} ends on {day}', ['plan' => $plan->name, 'day' => $day]), [
            $then->isNone()
                ? w('{brand} has {plan} for free until {day}. Choose a plan before that date to go on.', ['brand' => $brand->business_name, 'plan' => $plan->name, 'day' => $day])
                : w('{brand} has {plan} for free until {day}. After that it’s on {then}, unless you choose a plan.', ['brand' => $brand->business_name, 'plan' => $plan->name, 'day' => $day, 'then' => $then->name]),
            w('You decide, and nothing is charged by itself. Whatever happens, your confirmed bookings stay as they are.'),
        ], [], ['label' => w('See the plans'), 'url' => self::page()], self::because($brand));
    }

    public static function ended(BrandProfile $brand, Plan $now): self
    {
        return new self($now->isNone() ? w('The free time of {brand} is over', ['brand' => $brand->business_name]) : w('{brand} is on {now} now', ['brand' => $brand->business_name, 'now' => $now->name]), [
            $now->isNone()
                ? w('The free time of {brand} is over. Confirmed bookings and live invitations stay as they are.', ['brand' => $brand->business_name])
                : w('Your time on a paid plan is over, so {brand} is on {now}. Confirmed bookings and live invitations stay as they are.', ['brand' => $brand->business_name, 'now' => $now->name]),
            $now->isNone() ? w('For new invitations and bookings, choose a plan whenever you like.') : w('You can choose a plan again whenever you like.'),
        ], [], ['label' => w('See the plans'), 'url' => self::page()], self::because($brand));
    }

    private static function page(): string
    {
        return url('/settings/plan');
    }

    private static function because(BrandProfile $brand): string
    {
        return w('You get this because it is about the plan of {brand}.', ['brand' => $brand->business_name]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->inTheirs($this->heading));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->inTheirs($this->heading),
            'lines' => array_map($this->inTheirs(...), $this->lines),
            'facts' => $this->facts,
            'action' => ['label' => $this->inTheirs($this->action['label'])] + $this->action,
            'sent' => $this->inTheirs($this->why),
        ]);
    }
}
