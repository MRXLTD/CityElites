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
        return new Envelope(subject: w('{code} is your {app} confirmation code', ['code' => $this->code]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => w('Confirm your email'),
            'intro' => $this->type === 'brand' ? w('Enter this code to open your brand account.') : w('Enter this code to send us your request.'),
            'minutes' => Signup::MINUTES,
            'action' => null,
            'note' => w('Didn’t ask for this? You can ignore it: no account is opened without the code.'),
            'sent' => w('Sent because someone asked to join with {email}.', ['email' => $this->email]),
        ]);
    }
}
