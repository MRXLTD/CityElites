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
        return new Envelope(subject: $this->code.' is your code to '.$this->words());
    }

    public function content(): Content
    {
        $leaves = $this->what === 'leave';

        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => $leaves ? 'Confirm that you’re leaving' : 'Confirm your new password',
            'intro' => 'Enter this code to '.$this->words().'.',
            'minutes' => ConfirmCodes::MINUTES,
            'action' => null,
            'note' => ($leaves
                ? 'Didn’t ask for this? Then don’t share the code: nothing is cancelled without it.'
                : 'Didn’t ask for this? Then don’t share the code: your password stays as it is without it.')
                .' Somebody may be using a device where you’re logged in, so check Privacy & security.',
            'sent' => 'Sent because someone logged in as '.$this->user->email.' asked to '.$this->words(false).'.',
        ]);
    }

    private function words(bool $yours = true): string
    {
        if ($this->what !== 'leave') {
            return $yours ? 'change your password' : 'change the password';
        }
        $what = $this->user->account_type === 'influencer' ? 'card' : 'membership';

        return $yours ? "cancel your {$what}" : "cancel the {$what}";
    }
}
