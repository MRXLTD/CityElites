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
                $waitlisted ? 'Thank you for asking to join '.config('app.name').'. We have placed your request on our waitlist.'
                    : 'Thank you for asking to join '.config('app.name').'. It means a lot that you’d like to be part of it, and we’re sorry that we can’t offer you a membership right now.',
                $reason,
                match (true) {
                    $waitlisted && $here => 'You can’t publish or invite yet. We will email you as soon as a place opens up.',
                    $waitlisted => 'We will email you as soon as a place opens up.',
                    $this->request->ask_again_at?->isFuture() => 'You’re warmly welcome to apply again from '.$this->request->ask_again_at->format('d.m.Y').'. We’ll remind you when the day has come.',
                    default => 'You’re warmly welcome to apply again.',
                },
            ])),
            'sent' => 'Sent to '.$this->request->email.' about your membership request.',
        ]);
    }
}
