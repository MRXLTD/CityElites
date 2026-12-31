<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The login in the button of an email (user decision 2026-12-31): whoever taps it is
 * logged in and lands on the very page. Each email has one of its own that works once,
 * for DAYS days, and until the password or the address changes. Never in emails about
 * money, which are passed on to accountants, nor in those for admins (AppLink::to()).
 */
class EmailLogins extends LoginCodes
{
    protected const PURPOSE = 'email';

    public const DAYS = 7;

    /** Null for whoever has no address to log in with, and for the made-up members of a preview. */
    public function for(?User $user): ?string
    {
        $person = $user?->exists ? $user->mailbox() : null;
        // Emails leave after the answer: their account may be gone by then.
        if (! $person?->mayLogIn() || ! User::query()->whereKey($person->id)->exists()) {
            return null;
        }
        $token = Str::random(48);
        LoginCode::query()->create([
            'user_id' => $person->id,
            'purpose' => self::PURPOSE,
            // Nobody is told a code: this row opens by its link alone.
            'code_hash' => $this->hash(Str::random(48)),
            'link_hash' => $this->hash($token),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    /** The buttons in their mailbox log nobody in any more. */
    public function end(User $user): void
    {
        $this->rows()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
    }
}
