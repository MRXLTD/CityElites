<?php

namespace App\Mail;

use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To the member: the team answered in their Support request. The conversation
 * goes on in the app; a suspended member can't open it, so this email is all of it.
 */
class SupportTicketReplyMail extends Mailable
{
    public function __construct(public SupportTicket $ticket, public SupportMessage $message) {}

    public function envelope(): Envelope
    {
        $from = new Address((string) config('app.support_email'), (string) config('app.name'));

        return new Envelope(from: $from, subject: w('{name} replied', ['name' => w(SupportDesk::NAME)]));
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.support.ticket-reply',
            text: 'emails.support.ticket-reply-text',
            with: [
                'ticket' => $this->ticket,
                'm' => $this->message,
                'name' => (string) $this->ticket->user?->displayName(),
                'url' => $this->isWhole() ? null : AppLink::to(SupportDesk::path($this->ticket), $this->ticket->user),
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if (! $this->isWhole() || ! $this->message->attachment_path) {
            return [];
        }
        $file = Attachment::fromStorageDisk('local', $this->message->attachment_path)->as($this->message->attachment_name ?? basename($this->message->attachment_path));

        return [$this->message->attachment_mime ? $file->withMime($this->message->attachment_mime) : $file];
    }

    private function isWhole(): bool
    {
        return (bool) $this->ticket->user?->isSuspended();
    }
}
