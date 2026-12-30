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
        return new Envelope(subject: $this->total === 1 ? '1 new invitation for you this week' : $this->total.' new invitations for you this week');
    }

    public function content(): Content
    {
        return new Content(html: 'emails.invitations', text: 'emails.invitations-text', with: [
            'heading' => 'New for you this week',
            'line' => 'Hello '.$this->user->displayName().', '.($this->total === 1 ? 'this invitation suits you.' : 'these invitations suit you.'),
            'invitations' => $this->invitations,
            'more' => $this->total - count($this->invitations),
            'action' => ['label' => 'See them in Discover', 'url' => AppLink::to('/discover')],
            ...$this->foot($this->user, $this->kind),
        ]);
    }
}
