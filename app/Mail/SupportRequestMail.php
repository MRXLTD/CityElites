<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the support address: a member's Support request from the app (reply-to the member). */
class SupportRequestMail extends Mailable
{
    public function __construct(public ContactMessage $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->request->email, $this->request->name)],
            subject: 'Support request from '.$this->request->name,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.support.request-text', with: [
            'm' => $this->request,
            'url' => url('/admin/messages/'.$this->request->id),
        ]);
    }
}
