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
        return new Content(text: 'emails.membership.decision');
    }
}
