<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeSwitchedOff;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Messages nobody has read for an hour: one email for all of them, and no other until they are read. */
class UnreadMessagesMail extends Mailable
{
    use CanBeSwitchedOff;

    public string $kind = 'messages';

    /** @param list<array{name: string, code: string, title: string, count: int, preview: string}> $conversations */
    public function __construct(public User $user, public array $conversations) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading());
    }

    private function heading(): string
    {
        return count($this->conversations) === 1
            ? $this->conversations[0]['name'].($this->conversations[0]['count'] === 1 ? ' wrote to you' : ' sent you '.$this->conversations[0]['count'].' messages')
            : 'You have messages in '.count($this->conversations).' conversations';
    }

    public function content(): Content
    {
        $one = count($this->conversations) === 1;

        return new Content(html: 'emails.unread', text: 'emails.unread-text', with: [
            'heading' => $this->heading(),
            'conversations' => $this->conversations,
            'action' => ['label' => $one ? 'Answer' : 'Open the Inbox', 'url' => url($one ? '/inbox/'.$this->conversations[0]['code'] : '/inbox')],
            ...$this->foot($this->user, $this->kind),
        ]);
    }
}
