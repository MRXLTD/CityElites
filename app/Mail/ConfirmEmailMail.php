<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A code that proves an email address: a new address for an account
 * (`$change`) or, in the retired sign-up, a new account's own.
 */
class ConfirmEmailMail extends Mailable
{
    public const MINUTES = 10;

    public function __construct(public string $email, public string $code, public bool $change) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.($this->change ? ' confirms your new email address' : ' is your '.config('app.name').' verification code'));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => $this->change ? w('Confirm your new email') : w('Confirm your email'),
            'intro' => $this->change ? w('Enter this code in your account to start using this address.') : w('Enter this code to confirm your address.'),
            'minutes' => self::MINUTES,
            'action' => null,
            'note' => w('Didn’t ask for this? You can ignore it: nothing changes without the code.'),
            'sent' => $this->change ? w('Sent because a member asked to use {email} for their account.', ['email' => $this->email]) : w('Sent to confirm {email}.', ['email' => $this->email]),
        ]);
    }
}
