<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeSwitchedOff;
use App\Models\User;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Once a week: the new invitations that suit a creator (user decision 2026-12-25). */
class WeeklyInvitationsMail extends Mailable
{
    use CanBeSwitchedOff;

    public string $kind = 'invitations';

    /** @param list<array{title: string, brand: string, place: string, dates: string, image: string|null, url: string}> $invitations */
    public function __construct(public User $user, public array $invitations, public int $total) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->total === 1 ? w('1 new invitation for you this week') : w('{total} new invitations for you this week', ['total' => $this->total]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.invitations', text: 'emails.invitations-text', with: [
            'heading' => w('New for you this week'),
            'line' => $this->total === 1
                ? w('Hello {name}, this invitation suits you.', ['name' => $this->user->displayName()])
                : w('Hello {name}, these invitations suit you.', ['name' => $this->user->displayName()]),
            'invitations' => $this->invitations,
            'more' => $this->total - count($this->invitations),
            'action' => ['label' => w('See them in Discover'), 'url' => AppLink::to('/discover')],
            ...$this->foot($this->user, $this->kind),
        ]);
    }
}
