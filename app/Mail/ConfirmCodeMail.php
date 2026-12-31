<?php

namespace App\Mail;

use App\Domain\Identity\ConfirmCodes;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A code that confirms cancelling a card (a brand's membership) or a new password: it says which, and logs nobody in. */
class ConfirmCodeMail extends Mailable
{
    /** @param  string  $what  one of ConfirmCodes::FOR */
    public function __construct(public User $user, public string $code, public string $what) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: w('{code} is your code to {words}', ['code' => $this->code, 'words' => $this->words()]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => match ($this->what) { 'leave' => w('Confirm that you’re leaving'), 'handover' => w('Confirm the new owner'), default => w('Confirm your new password') },
            'intro' => w('Enter this code to {words}.', ['words' => $this->words()]),
            'minutes' => ConfirmCodes::MINUTES,
            'action' => null,
            'note' => match ($this->what) {
                'leave' => w('Didn’t ask for this? Then don’t share the code: nothing is cancelled without it. Somebody may be using a device where you’re logged in, so check Privacy & security.'),
                'handover' => w('Didn’t ask for this? Then don’t share the code: your brand stays yours without it. Somebody may be using a device where you’re logged in, so check Privacy & security.'),
                default => w('Didn’t ask for this? Then don’t share the code: your password stays as it is without it. Somebody may be using a device where you’re logged in, so check Privacy & security.'),
            },
            'sent' => w('Sent because someone logged in as {email} asked to {words}.', ['email' => $this->user->email, 'words' => $this->words(false)]),
        ]);
    }

    private function words(bool $yours = true): string
    {
        if ($this->what === 'handover') {
            return $yours ? w('hand your brand on') : w('hand the brand on');
        }
        if ($this->what !== 'leave') {
            return $yours ? w('change your password') : w('change the password');
        }
        if ($this->user->account_type === 'influencer') {
            return $yours ? w('cancel your card') : w('cancel the card');
        }

        return $yours ? w('cancel your membership') : w('cancel the membership');
    }
}
