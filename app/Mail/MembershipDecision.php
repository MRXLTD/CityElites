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
        return new Envelope(subject: w('Your {app} membership request'));
    }

    public function content(): Content
    {
        $waitlisted = $this->request->status === 'waitlisted';
        $here = $this->request->user_id !== null;
        $reason = trim((string) $this->request->decision_reason);

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => w('Hello {name}', ['name' => $this->request->name]),
            'lines' => array_values(array_filter([
                $waitlisted ? w('Thank you for asking to join {app}. We have placed your request on our waitlist.')
                    : w('Thank you for asking to join {app}. It means a lot that you’d like to be part of it, and we’re sorry that we can’t offer you a membership right now.'),
                $reason,
                match (true) {
                    $waitlisted && $here => w('You can’t publish or invite yet. We will email you as soon as a place opens up.'),
                    $waitlisted => w('We will email you as soon as a place opens up.'),
                    $this->request->ask_again_at?->isFuture() => w('You’re warmly welcome to apply again from {date}. We’ll remind you when the day has come.', ['date' => $this->request->ask_again_at->format('d.m.Y')]),
                    default => w('You’re warmly welcome to apply again.'),
                },
            ])),
            'sent' => w('Sent to {email} about your membership request.', ['email' => $this->request->email]),
        ]);
    }
}
