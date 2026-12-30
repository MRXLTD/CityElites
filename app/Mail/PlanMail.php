<?php

namespace App\Mail;

use App\Domain\Billing\Currency;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Models\BrandProfile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/** About a brand's plan: an invoice, a payment that failed, free months that end, and what comes after. */
class PlanMail extends Mailable
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts
     * @param  array{label: string, url: string}  $action
     */
    private function __construct(public string $heading, public array $lines, public array $facts, public array $action, public string $why) {}

    public static function invoice(BrandProfile $brand, Invoice $invoice): self
    {
        return new self('Your invoice'.($invoice->number ? ' '.$invoice->number : ''), [
            "Thank you. This is the invoice for the plan of {$brand->business_name}. It’s paid, so there’s nothing left to do.",
        ], [
            'Amount' => Plan::money($invoice->total_cents, Currency::of($invoice->currency)),
            'Date' => $invoice->issued_at->format('d.m.Y'),
        ], ['label' => 'See the invoice', 'url' => (string) ($invoice->page_url ?: self::page())], "You get this because invoices of {$brand->business_name} go to this address. Change it under Your plan, Card and billing.");
    }

    public static function failed(BrandProfile $brand, Invoice $invoice): self
    {
        return new self('A payment didn’t go through', [
            'We couldn’t collect '.Plan::money($invoice->total_cents, Currency::of($invoice->currency))." for the plan of {$brand->business_name}.",
            'Nothing changes for now: we try again over the next days. Please check that the card is still valid, or add another one.',
        ], [], ['label' => 'Look at your plan', 'url' => self::page()], self::because($brand));
    }

    /** Two weeks before free months are over. */
    public static function ending(BrandProfile $brand, Plan $plan, Carbon $until, Plan $then): self
    {
        $day = $until->format('d.m.Y');

        return new self("Your free time on {$plan->name} ends on {$day}", [
            "{$brand->business_name} has {$plan->name} for free until {$day}. ".($then->isNone() ? 'Choose a plan before that date to go on.' : "After that it’s on {$then->name}, unless you choose a plan."),
            'You decide, and nothing is charged by itself. Whatever happens, your confirmed bookings stay as they are.',
        ], [], ['label' => 'See the plans', 'url' => self::page()], self::because($brand));
    }

    public static function ended(BrandProfile $brand, Plan $now): self
    {
        return new self($now->isNone() ? "The free time of {$brand->business_name} is over" : "{$brand->business_name} is on {$now->name} now", [
            ($now->isNone() ? "The free time of {$brand->business_name} is over." : "Your time on a paid plan is over, so {$brand->business_name} is on {$now->name}.").' Confirmed bookings and live invitations stay as they are.',
            $now->isNone() ? 'For new invitations and bookings, choose a plan whenever you like.' : 'You can choose a plan again whenever you like.',
        ], [], ['label' => 'See the plans', 'url' => self::page()], self::because($brand));
    }

    private static function page(): string
    {
        return url('/settings/plan');
    }

    private static function because(BrandProfile $brand): string
    {
        return "You get this because it is about the plan of {$brand->business_name}.";
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->heading,
            'lines' => $this->lines,
            'facts' => $this->facts,
            'action' => $this->action,
            'sent' => $this->why,
        ]);
    }
}
