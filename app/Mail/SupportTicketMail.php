<?php

namespace App\Mail;

use App\Domain\SupportDesk\SupportMessage;
use App\Domain\SupportDesk\SupportTicket;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the admins: a member opened a Support request or wrote in one. Answer in the admin. */
class SupportTicketMail extends Mailable
{
    public function __construct(public SupportTicket $ticket, public SupportMessage $message, public bool $first) {}

    public function envelope(): Envelope
    {
        $name = (string) $this->ticket->user?->displayName();

        return new Envelope(subject: ($this->first ? 'Support request from ' : 'New message from ').$name.' ['.$this->ticket->code.']');
    }

    public function content(): Content
    {
        return new Content(html: 'emails.support.ticket', text: 'emails.support.ticket-text', with: [
            'ticket' => $this->ticket,
            'm' => $this->message,
            'first' => $this->first,
            'url' => url('/admin/support/'.$this->ticket->code),
            'off' => route('admin.security.index').'#emails',
        ]);
    }
}
