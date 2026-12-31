<?php

namespace App\Domain\Membership;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;

/**
 * The name in a member's link. They choose it once, in the first setup (user
 * decision 2026-12-26), where the one we made for them is filled in. After the
 * setup only our team can change it, so that links people have shared keep working.
 */
final class Username
{
    public const MIN = 3;

    public const MAX = 30;

    /** Nobody may look like us. */
    private const OURS = ['support', 'help', 'official', 'staff', 'moderator', 'administrator'];

    public static function isOpen(User $user): bool
    {
        return $user->account_type !== 'team' && $user->setup_completed_at === null;
    }

    /** As they may type it: "@Mia.Travels " is mia-travels. */
    public static function clean(string $typed): string
    {
        return (string) preg_replace('/[\s._]+/', '-', ltrim(Str::lower(trim($typed)), '@'));
    }

    /** What is wrong with it, or null when they can have it. */
    public static function problem(User $user, string $username): ?string
    {
        if ($username === $user->username) {
            return null;
        }

        return match (true) {
            strlen($username) < self::MIN => w('Use at least {min} characters.', ['min' => self::MIN]),
            strlen($username) > self::MAX => w('Use at most {max} characters.', ['max' => self::MAX]),
            ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $username) => w('Use letters, numbers and single hyphens.'),
            self::isReserved($username), User::query()->where('username', $username)->exists() => w('This username is taken.'),
            default => null,
        };
    }

    /** The same as a rule of the validator. */
    public static function rule(User $user): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($user) {
            if ($problem = self::problem($user, (string) $value)) {
                $fail($problem);
            }
        };
    }

    private static function isReserved(string $username): bool
    {
        $plain = str_replace('-', '', $username);

        return in_array($username, [...User::reservedUsernames(), ...self::OURS], true) || $plain === str_replace('-', '', Str::slug((string) config('app.name')));
    }
}
