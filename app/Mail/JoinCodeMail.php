<?php

namespace App\Mail;

use App\Domain\Membership\BrandSignup;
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
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => 'Confirm your email',
            'intro' => 'Enter this code on the website to open your brand account.',
            'minutes' => BrandSignup::MINUTES,
            'action' => null,
            'note' => 'Didn’t ask for this? You can ignore it: no account is opened without the code.',
            'sent' => 'Sent because someone registered a brand with '.$this->email.'.',
        ]);
    }
}
