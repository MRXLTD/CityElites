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
        return new Envelope(subject: 'You’re welcome to apply again');
    }

    public function content(): Content
    {
        $here = $this->request->user_id !== null;

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => 'Hello '.$this->request->name,
            'lines' => [
                'Some time ago you asked to join '.config('app.name').', and we couldn’t offer you a membership then.',
                'A lot can change in a while. If you’d still like to be part of it, we’d be happy to look at your request again.',
            ],
            'action' => ['label' => 'Apply again', 'url' => $here ? AppLink::to('/') : url($this->request->isCreator() ? '/join' : '/join/brand')],
            'sent' => 'Sent once to '.$this->request->email.', because you asked to join.',
        ]);
    }
}
