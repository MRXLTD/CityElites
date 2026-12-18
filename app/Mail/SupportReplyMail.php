<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The admin's answer to a Support request or a Contact message: branded, from
 * the support address (never noreply) so the member can simply reply and the
 * conversation goes on by email; their own message is quoted below.
 */
class SupportReplyMail extends Mailable
{
    public function __construct(public ContactMessage $request) {}

    public function envelope(): Envelope
    {
        $from = new Address((string) config('app.support_email'), (string) config('app.name'));

        return new Envelope(from: $from, replyTo: [$from], subject: 'Re: your message to '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.support.reply',
            text: 'emails.support.reply-text',
            with: ['wordmark' => LoginCodeMail::wordmark((string) config('app.name')), 'm' => $this->request],
        );
    }
}
