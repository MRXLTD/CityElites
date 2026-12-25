<?php

namespace App\Mail;

use App\Domain\Notices\NoticeKind;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Something in the admin that wants a person: what it is, and a button that opens it. */
class AdminNoticeMail extends Mailable
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts
     */
    public function __construct(public string $kind, public string $heading, public array $lines, public array $facts, public string $link, public string $label = 'Open it in the admin') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->heading,
            'lines' => $this->lines,
            'facts' => array_filter($this->facts, fn (string $value) => $value !== ''),
            'action' => ['label' => $this->label, 'url' => $this->link],
            'sent' => 'You get this because “'.NoticeKind::ADMIN_LABELS[$this->kind].'” is on for your admin account.',
            'off' => route('admin.security.index').'#emails',
        ]);
    }
}
