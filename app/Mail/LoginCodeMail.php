<?php

namespace App\Mail;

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
    public function __construct(public User $user, public string $code, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' is your '.config('app.name').' login code');
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.auth.login-code',
            text: 'emails.auth.login-code-text',
            with: ['wordmark' => self::wordmark((string) config('app.name')), 'minutes' => \App\Domain\Identity\LoginCodes::MINUTES, 'join' => false, 'email' => $this->user->email],
        );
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
