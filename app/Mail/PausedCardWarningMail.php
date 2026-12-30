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
        return new Envelope(subject: 'Your '.config('app.name').' '.$this->what().' will be cancelled in 7 days');
    }

    /** Brands have no card. */
    private function what(): string
    {
        return $this->user->account_type === 'brand' ? 'membership' : 'card';
    }

    public function content(): Content
    {
        $on = $this->on->format('d.m.Y');

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => 'Your '.$this->what().' will be cancelled in 7 days',
            'lines' => [
                'Hello '.$this->user->displayName().', your membership has been paused for almost a year. It will be cancelled on '.$on.'.',
                'Log in before then to keep it: your membership comes back at once.',
            ],
            'action' => ['label' => 'Reactivate my '.$this->what(), 'url' => AppLink::to('/')],
            'note' => 'If you do nothing, your account is closed for good.'.($this->what() === 'card' ? ' A new application would be reviewed at our discretion.' : ''),
            'sent' => 'Sent to '.$this->user->mailbox()?->email.', the address of your paused membership.',
        ]);
    }
}
