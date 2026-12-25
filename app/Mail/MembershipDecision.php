<?php

namespace App\Mail;

use App\Domain\Membership\MembershipRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MembershipDecision extends Mailable
{
    public function __construct(public MembershipRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.config('app.name').' membership request');
    }

    public function content(): Content
    {
        $waitlisted = $this->request->status === 'waitlisted';
        $here = $this->request->user_id !== null;
        $reason = trim((string) $this->request->decision_reason);

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => 'Hello '.$this->request->name,
            'lines' => array_values(array_filter([
                'Thank you for asking to join '.config('app.name').'.',
                $waitlisted ? 'We have placed your request on our waitlist.' : 'We are not able to offer you a membership at the moment.',
                $reason,
                match (true) {
                    $waitlisted && $here => 'You can’t publish or invite yet. We will email you as soon as a place opens up.',
                    $waitlisted => 'We will email you as soon as a place opens up.',
                    $here => 'If something has changed, log in and write to us with Get support.',
                    default => 'You are welcome to apply again later.',
                },
            ])),
            'sent' => 'Sent to '.$this->request->email.' about your membership request.',
        ]);
    }
}
