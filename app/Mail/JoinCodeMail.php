<?php

namespace App\Mail;

use App\Domain\Membership\Signup;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The code somebody enters to confirm their email when they join (the login email's look, no button). */
class JoinCodeMail extends Mailable
{
    public function __construct(public string $email, public string $code, public string $type = 'creator') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' is your '.config('app.name').' confirmation code');
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => 'Confirm your email',
            'intro' => $this->type === 'brand' ? 'Enter this code to open your brand account.' : 'Enter this code to send us your request.',
            'minutes' => Signup::MINUTES,
            'action' => null,
            'note' => 'Didn’t ask for this? You can ignore it: no account is opened without the code.',
            'sent' => 'Sent because someone asked to join with '.$this->email.'.',
        ]);
    }
}
