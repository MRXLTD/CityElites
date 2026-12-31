<?php

namespace App\Domain\Identity;

use App\Domain\Words\Words;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/**
 * Forgot password: one email with a 6-digit code (the login code's rules) and
 * a link to the website's new-password page. The link carries Laravel's own
 * reset token; a right code is traded for a fresh one (`exchange`), which
 * ends the emailed link.
 */
class ResetCodes extends LoginCodes
{
    protected const PURPOSE = 'reset';

    public function send(string $email, ?string $appScheme = null): void
    {
        $user = User::findByEmail($email);
        if (! $user || ! $user->mayLogIn() || $this->throttled($user)) {
            return;
        }
        $this->mail($user, Password::broker()->createToken($user));
    }

    /** Emails the code beside the link (also for Laravel's own reset requests, User::sendPasswordResetNotification). */
    public function mail(User $user, string $token): void
    {
        $code = $this->issue($user, $token);
        $url = url('/password/reset/'.$token).'?email='.urlencode($user->email);

        Mail::to($user->email)->locale(Words::ofEmail((string) $user->email))->send(new PasswordResetMail($user, $code, $url));
    }

    /** A reset token for the right code, else null (a wrong try counts). */
    public function exchange(string $email, string $code): ?string
    {
        $user = $this->verifyCode($email, $code);

        return $user && $user->mayLogIn() ? Password::broker()->createToken($user) : null;
    }

    /** Once the password is changed, a code still open must not change it again. */
    public function spend(User $user): void
    {
        $this->rows()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
    }

    /** How long the emailed link works. */
    public static function linkMinutes(): int
    {
        return (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
    }
}
