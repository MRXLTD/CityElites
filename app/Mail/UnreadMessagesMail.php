<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeSwitchedOff;
use App\Models\User;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Messages nobody has read for an hour: one email for all of them, and no other until they are read. */
class UnreadMessagesMail extends Mailable
{
    use CanBeSwitchedOff;

    public string $kind = 'messages';

    /**
     * @param  list<array{name: string, code: string, title: string, count: int, preview: string}>  $conversations
     * @param  string|null  $brand  who got the messages, for somebody who works for several brands
     */
    public function __construct(public User $user, public array $conversations, public ?string $brand = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading());
    }

    private function heading(): string
    {
        $to = $this->brand ?? 'you';

        return count($this->conversations) === 1
            ? $this->conversations[0]['name'].($this->conversations[0]['count'] === 1 ? " wrote to {$to}" : " sent {$to} ".$this->conversations[0]['count'].' messages')
            : ($this->brand === null ? 'You have' : "{$to} has").' messages in '.count($this->conversations).' conversations';
    }

    public function content(): Content
    {
        $one = count($this->conversations) === 1;

        return new Content(html: 'emails.unread', text: 'emails.unread-text', with: [
            'heading' => $this->heading(),
            'conversations' => $this->conversations,
            'action' => ['label' => $one ? 'Answer' : 'Open the Inbox', 'url' => AppLink::to($one ? '/inbox/'.$this->conversations[0]['code'] : '/inbox')],
            ...$this->foot($this->user, $this->kind),
        ]);
    }
}
