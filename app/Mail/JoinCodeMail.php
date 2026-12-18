<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The code a brand enters to confirm its email when registering (the login email's look, no button). */
class JoinCodeMail extends Mailable
{
    public function __construct(public string $email, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' is your '.config('app.name').' confirmation code');
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.auth.login-code',
            text: 'emails.auth.login-code-text',
            with: ['wordmark' => LoginCodeMail::wordmark((string) config('app.name')), 'minutes' => \App\Domain\Membership\BrandSignup::MINUTES, 'join' => true, 'url' => null],
        );
    }
}
