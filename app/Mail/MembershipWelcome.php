<?php

namespace App\Mail;

use App\Domain\Identity\LoginCodes;
use App\Models\User;
use App\Support\AppLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent when a membership is approved (the account exists by then). Creators
 * get their card, drawn with its number, and an "Activate your card" button
 * (activationUrl): the number signs them in once. Brands have set themselves
 * up by then and hear that they can publish now; only one from an older brand
 * request is told to log in with their email.
 */
class MembershipWelcome extends Mailable
{
    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: w('Welcome to {app}, {firstName}', ['firstName' => $this->firstName()]));
    }

    public function content(): Content
    {
        $creator = $this->user->account_type === 'influencer';
        $here = ! $creator && $this->user->setup_completed_at !== null;
        $number = $creator ? $this->user->cardNumber() : null;

        return new Content(
            html: 'emails.membership.welcome',
            text: 'emails.membership.welcome-text',
            with: [
                'wordmark' => LoginCodeMail::wordmark((string) config('app.name')),
                'first' => $this->firstName(),
                'creator' => $creator,
                'here' => $here,
                'number' => $number ? substr($number, 0, 4).' '.substr($number, 4) : null,
                'name' => $creator ? (string) ($this->user->influencerProfile?->known_as ?: $this->user->name) : (string) $this->user->name,
                'url' => match (true) {
                    $creator => self::activationUrl((string) $number),
                    $here => AppLink::to('/invitations/new', $this->user),
                    default => AppLink::to('/', $this->user),
                },
            ],
        );
    }

    /**
     * The button: on an iPhone with the app it opens the app, which activates
     * at once (`<scheme>://activate/<number>`); anywhere else the website's
     * activation page with the number filled in.
     */
    public static function activationUrl(string $number): string
    {
        $scheme = LoginCodes::appSchemes()[0] ?? null;

        return url('/activate/'.$number).($scheme ? '?app='.rawurlencode($scheme) : '');
    }

    private function firstName(): string
    {
        return (string) (preg_split('/\s+/', trim((string) $this->user->name))[0] ?? '');
    }
}
