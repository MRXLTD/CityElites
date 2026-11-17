<?php

namespace App\Mail;

use App\Domain\Membership\MembershipRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MembershipInvite extends Mailable
{
    public function __construct(public MembershipRequest $request, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to '.config('app.name').': your membership is approved');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.membership.invite');
    }
}
