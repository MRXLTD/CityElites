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
        $of = $this->conversations[0];
        $in = ['from' => $of['name'], 'to' => $this->brand, 'count' => $of['count'], 'conversations' => count($this->conversations)];

        return match (true) {
            count($this->conversations) > 1 => $this->brand === null ? w('You have messages in {conversations} conversations', $in) : w('{to} has messages in {conversations} conversations', $in),
            $of['count'] === 1 => $this->brand === null ? w('{from} wrote to you', $in) : w('{from} wrote to {to}', $in),
            default => $this->brand === null ? w('{from} sent you {count} messages', $in) : w('{from} sent {to} {count} messages', $in),
        };
    }

    public function content(): Content
    {
        $one = count($this->conversations) === 1;

        return new Content(html: 'emails.unread', text: 'emails.unread-text', with: [
            'heading' => $this->heading(),
            'conversations' => $this->conversations,
            'action' => ['label' => $one ? w('Answer') : w('Open the Inbox'), 'url' => AppLink::to($one ? '/inbox/'.$this->conversations[0]['code'] : '/inbox', $this->user)],
            ...$this->foot($this->user, $this->kind),
        ]);
    }
}
