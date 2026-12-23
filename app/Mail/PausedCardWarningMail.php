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
        $on = $this->on->format('j F Y');

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => 'Your card will be cancelled in 7 days',
            'lines' => [
                'Hello '.$this->user->displayName().', your membership has been paused for almost a year. Your card will be cancelled on '.$on.'.',
                'Log in before then to keep it: your membership comes back at once.',
            ],
            'action' => ['label' => 'Reactivate my card', 'url' => url('/login')],
            'note' => 'If you do nothing, your card and account are closed for good, and a new application would be reviewed at our discretion.',
            'sent' => 'Sent to '.$this->user->email.', the address of your paused membership.',
        ]);
    }
}
