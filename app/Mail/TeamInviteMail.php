<?php

namespace App\Mail;

use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks somebody into a brand's team. Without a token the address can't join (a
 * creator's card or another brand belongs to it): that is said here, and never to the brand.
 */
class TeamInviteMail extends Mailable
{
    public function __construct(public TeamInvite $invite, public ?string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading());
    }

    private function heading(): string
    {
        return w('{brand} invites you to its team', ['brand' => $this->invite->brand->business_name]);
    }

    public function content(): Content
    {
        $brand = (string) $this->invite->brand->business_name;
        $by = $this->invite->inviter?->name;

        return new Content(html: 'emails.message', text: 'emails.message-text', with: [
            'heading' => $this->heading(),
            'lines' => $this->token !== null ? [
                $by ? w('{by} wants you on the team of {brand} on {app}, where they host creators.', ['by' => $by, 'brand' => $brand]) : w('They want you on the team of {brand} on {app}, where they host creators.', ['brand' => $brand]),
                $this->invite->role === TeamMember::STAFF
                    ? w('You look after their invitations, requests and bookings, write with creators, and scan their cards when they arrive.')
                    : w('You manage the brand with them: its profile, team, locations and plan, and everything about its invitations and bookings.'),
            ] : [
                $by ? w('{by} wants you on the team of {brand} on {app}.', ['by' => $by, 'brand' => $brand]) : w('They want you on the team of {brand} on {app}.', ['brand' => $brand]),
                w('This address already has an account of its own, and one login is for one account. Ask them to invite another address of yours.'),
            ],
            'facts' => [],
            'action' => $this->token !== null ? ['label' => w('Join the team'), 'url' => url('/team/'.$this->token)] : ['label' => w('Open {app}'), 'url' => url('/')],
            'note' => $this->token !== null ? w('The link works for {invite_days} days. Not expecting this? Ignore it, and nothing happens.', ['invite_days' => Team::INVITE_DAYS]) : w('Not expecting this? Ignore it, and nothing happens.'),
            'sent' => w('Sent to {email} because {brand} invited it.', ['email' => $this->invite->email, 'brand' => $brand]),
        ]);
    }
}
