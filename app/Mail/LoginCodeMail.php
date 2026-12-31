<?php

namespace App\Mail;

use App\Domain\Identity\LoginCodes;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The login email: a 6-digit code and a one-time sign-in button. The code
 * opens the subject ("123456 is your … login code") so iPhones offer it above
 * the keyboard and mail previews show it.
 */
class LoginCodeMail extends Mailable
{
    public function __construct(public User $user, public string $code, public ?string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: w('{code} is your {app} login code', ['code' => $this->code]));
    }

    public function content(): Content
    {
        $app = (string) config('app.name');

        return new Content(html: 'emails.auth.code', text: 'emails.auth.code-text', with: [
            'heading' => w('Your login code'),
            'intro' => w('Enter this code in the app or on the website.'),
            'minutes' => LoginCodes::MINUTES,
            'action' => $this->url === null ? null : ['intro' => w('Or log in with one tap:'), 'label' => w('Log in to {app}'), 'url' => $this->url],
            'note' => w('Didn’t ask for this? You can ignore it: nobody can log in without the code or the button. Never share them, not even with us.'),
            'sent' => w('Sent because someone asked to log in as {email}.', ['email' => $this->user->email]),
        ]);
    }

    /**
     * The app name as the two-part wordmark the web draws (`wordmarkParts`):
     * split at the last space, else at the last capital, upper-cased.
     *
     * @return array{0: string, 1: string}
     */
    public static function wordmark(string $name): array
    {
        $name = trim($name);
        $at = strrpos($name, ' ');
        if ($at === false && preg_match_all('/[A-Z]/', $name, $m, PREG_OFFSET_CAPTURE) && count($m[0]) > 1) {
            $at = end($m[0])[1];
        }
        if ($at === false || $at === 0) {
            return [mb_strtoupper($name), ''];
        }

        return [mb_strtoupper(trim(substr($name, 0, $at))), mb_strtoupper(trim(substr($name, $at)))];
    }
}
