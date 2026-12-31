<?php

namespace App\Mail;

use App\Domain\Identity\ResetCodes;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Forgot password: a 6-digit code to type where it was asked for, and a
 * button to the website's new-password page. Laid out like the login email.
 */
class PasswordResetMail extends Mailable
{
    public function __construct(public User $user, public string $code, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: w('{code} is your {app} password reset code', ['code' => $this->code]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => w('Reset your password'),
            'intro' => w('Enter this code where you asked to reset your password.'),
            'minutes' => ResetCodes::MINUTES,
            'action' => ['intro' => w('Or choose a new password with this link. It works for {linkMinutes} minutes:', ['linkMinutes' => ResetCodes::linkMinutes()]), 'label' => w('Reset password'), 'url' => $this->url],
            'note' => w('Didn’t ask for this? You can ignore it: your password stays as it is. Never share the code or the link, not even with us.'),
            'sent' => w('Sent because someone asked to reset the password of {email}.', ['email' => $this->user->email]),
        ]);
    }
}
