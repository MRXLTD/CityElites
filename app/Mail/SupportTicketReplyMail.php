<?php

namespace App\Mail;

use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the member: the team answered in their Support request; the conversation goes on in the app. */
class SupportTicketReplyMail extends Mailable
{
    public function __construct(public SupportTicket $ticket, public SupportMessage $message) {}

    public function envelope(): Envelope
    {
        $from = new Address((string) config('app.support_email'), (string) config('app.name'));

        return new Envelope(from: $from, subject: config('app.name').' Support replied');
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.support.ticket-reply',
            text: 'emails.support.ticket-reply-text',
            with: [
                'wordmark' => LoginCodeMail::wordmark((string) config('app.name')),
                'ticket' => $this->ticket,
                'm' => $this->message,
                'name' => (string) $this->ticket->user?->displayName(),
                'url' => url('/me/support/'.$this->ticket->code),
            ],
        );
    }
}
