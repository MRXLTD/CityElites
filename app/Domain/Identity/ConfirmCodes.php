<?php

namespace App\Domain\Identity;

use App\Domain\Words\Words;
use App\Mail\ConfirmCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * A 6-digit code that confirms one thing for somebody who is signed in, with
 * the login code's rules and an email that says what it is for. It logs nobody
 * in, and a code for one thing does nothing else.
 */
class ConfirmCodes extends LoginCodes
{
    /** Cancel my card, a new password, and a brand's new owner (login_codes.purpose, ten letters at most). */
    public const FOR = ['leave', 'password', 'handover'];

    private string $what = 'leave';

    public function to(string $what): static
    {
        $this->what = in_array($what, self::FOR, true) ? $what : 'leave';

        return $this;
    }

    public function mail(User $user): void
    {
        if (! $this->throttled($user)) {
            Mail::to($user->email)->locale(Words::ofEmail((string) $user->email))->send(new ConfirmCodeMail($user, $this->issue($user, Str::random(48)), $this->what));
        }
    }

    protected function purpose(): string
    {
        return $this->what;
    }
}
