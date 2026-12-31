<?php

namespace App\Mail;

use App\Domain\Membership\MembershipRequest;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To somebody we could not take the last time, once, on the date the declined page told them (user decision 2026-12-30). */
class AskAgainMail extends Mailable
{
    public function __construct(public MembershipRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: w('You’re welcome to apply again'));
    }

    public function content(): Content
    {
        $here = $this->request->user_id !== null;

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => w('Hello {name}', ['name' => $this->request->name]),
            'lines' => [
                w('Some time ago you asked to join {app}, and we couldn’t offer you a membership then.'),
                w('A lot can change in a while. If you’d still like to be part of it, we’d be happy to look at your request again.'),
            ],
            'action' => ['label' => w('Apply again'), 'url' => $here ? AppLink::to('/', $this->request->user?->email === $this->request->email ? $this->request->user : null) : url($this->request->isCreator() ? '/join' : '/join/brand')],
            'sent' => w('Sent once to {email}, because you asked to join.', ['email' => $this->request->email]),
        ]);
    }
}
