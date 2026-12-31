<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeSwitchedOff;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An update of the Inbox as an email: what happened, the booking in four lines, one button. */
class NoticeMail extends Mailable
{
    use CanBeSwitchedOff;

    /** @param array<string, string> $facts */
    public function __construct(public User $user, public AppNotification $notice, public string $kind, public array $facts = []) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    /** A reminder is titled with the other side's name alone; its text says what it is about. */
    private function subjectLine(): string
    {
        return $this->notice->type === 'v2_reminder' ? (string) $this->notice->body : (string) $this->notice->title;
    }

    public function content(): Content
    {
        $title = $this->subjectLine();
        // The invitation's name alone would repeat the first fact.
        $body = in_array($this->notice->body, [$title, $this->facts['Invitation'] ?? null], true) ? '' : (string) $this->notice->body;

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $title,
            // An announcement may have paragraphs.
            'lines' => array_values(array_filter([w('Hello {name},', ['name' => $this->user->displayName()]), ...preg_split('/\R\s*\R/', $body) ?: []])),
            'facts' => $this->facts,
            'action' => ['label' => $this->button(), 'url' => AppLink::to((string) ($this->notice->url ?: ($this->notice->type === 'announcement' ? '/' : '/notifications')), $this->user)],
            ...$this->foot($this->user, $this->kind),
        ]);
    }

    private function button(): string
    {
        return match (true) {
            str_starts_with((string) $this->notice->url, '/inbox/') => w('Open the conversation'),
            $this->notice->type === 'announcement' => w('Open {app}'),
            $this->notice->type === 'v2_requested' && $this->user->account_type === 'influencer' => w('Answer the invitation'),
            $this->user->isBrandSide() && in_array($this->notice->type, ['v2_requested', 'v2_waitlisted', 'v2_promoted', 'v2_answer_reminder'], true) => w('Answer the request'),
            in_array($this->notice->type, ['v2_terms_proposed', 'v2_reschedule_requested', 'v2_arrival_asked', 'v2_delivery_overdue'], true) => w('Answer now'),
            in_array($this->notice->type, ['v2_gift_address_reminder', 'v2_gift_address', 'v2_gift_send_reminder', 'v2_gift_sent', 'v2_gift_arrived_reminder'], true) => w('Open the gift'),
            default => w('See the booking'),
        };
    }
}
