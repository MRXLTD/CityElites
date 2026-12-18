<?php

namespace App\Mail;

use App\Models\User;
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
        return new Envelope(subject: 'Your '.config('app.name').' card will be cancelled in 7 days');
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.membership.paused-warning',
            text: 'emails.membership.paused-warning-text',
            with: ['wordmark' => LoginCodeMail::wordmark((string) config('app.name')), 'name' => $this->user->displayName(), 'on' => $this->on->format('j F Y'), 'url' => url('/login'), 'email' => $this->user->email],
        );
    }
}
