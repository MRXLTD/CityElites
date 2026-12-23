<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To an admin's old address, once their account uses another one. */
class AdminEmailChangedMail extends Mailable
{
    public function __construct(public string $new) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your admin email was changed');
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => 'Your admin email was changed',
            'lines' => ['The email for your '.config('app.name').' admin account was changed to '.$this->new.'.'],
            'note' => 'If this was not you, contact the site owner at once.',
        ]);
    }
}
