<?php

namespace App\Mail;

use App\Models\User;
use App\Support\AppLink;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A week before a paused card is cancelled: one tap (log in) reactivates it. */
class PausedCardWarningMail extends Mailable
{
    public function __construct(public User $user, public CarbonInterface $on) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->user->account_type === 'brand' ? w('Your {app} membership will be cancelled in 7 days') : w('Your {app} card will be cancelled in 7 days'));
    }

    /** Brands have no card. */
    public function content(): Content
    {
        $on = $this->on->format('d.m.Y');
        $card = $this->user->account_type !== 'brand';

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $card ? w('Your card will be cancelled in 7 days') : w('Your membership will be cancelled in 7 days'),
            'lines' => [
                w('Hello {name}, your membership has been paused for almost a year. It will be cancelled on {on}.', ['name' => $this->user->displayName(), 'on' => $on]),
                w('Log in before then to keep it: your membership comes back at once.'),
            ],
            'action' => ['label' => $card ? w('Reactivate my card') : w('Reactivate my membership'), 'url' => AppLink::to('/', $this->user)],
            'note' => $card
                ? w('If you do nothing, your account is closed for good. A new application would be reviewed at our discretion.')
                : w('If you do nothing, your account is closed for good.'),
            'sent' => w('Sent to {email}, the address of your paused membership.', ['email' => $this->user->mailbox()?->email]),
        ]);
    }
}
