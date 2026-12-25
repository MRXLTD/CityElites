<?php

namespace App\Domain\Notices;

use App\Models\User;

/** The link at the foot of an email that turns its kind off, without logging in. */
final class EmailSwitch
{
    public static function url(User $user, string $kind): string
    {
        return url('/emails/off').'?'.http_build_query(self::query($user, $kind));
    }

    /** Where a mail app's own "Unsubscribe" posts to (RFC 8058: one click, no page). */
    public static function oneClick(User $user, string $kind): string
    {
        return url('/api/v1/emails/off').'?'.http_build_query(self::query($user, $kind));
    }

    /** @return array{member: string, kind: string, signature: string} */
    private static function query(User $user, string $kind): array
    {
        return ['member' => (string) $user->code, 'kind' => $kind, 'signature' => self::signature((string) $user->code, $kind)];
    }

    public static function matches(string $member, string $kind, string $signature): bool
    {
        return hash_equals(self::signature($member, $kind), $signature);
    }

    private static function signature(string $member, string $kind): string
    {
        return substr(hash_hmac('sha256', "emails-off|{$member}|{$kind}", (string) config('app.key')), 0, 32);
    }
}
