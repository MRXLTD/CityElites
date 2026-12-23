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
        return new Envelope(subject: $this->code.' is your '.config('app.name').' password reset code');
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => 'Reset your password',
            'intro' => 'Enter this code where you asked to reset your password.',
            'minutes' => ResetCodes::MINUTES,
            'action' => ['intro' => 'Or choose a new password with this link. It works for '.ResetCodes::linkMinutes().' minutes:', 'label' => 'Reset password', 'url' => $this->url],
            'note' => 'Didn’t ask for this? You can ignore it: your password stays as it is. Never share the code or the link, not even with us.',
            'sent' => 'Sent because someone asked to reset the password of '.$this->user->email.'.',
        ]);
    }
}
