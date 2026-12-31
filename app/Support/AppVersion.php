<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Which build of the iPhone app is asking: 0.14.0 and later say so with every request. */
final class AppVersion
{
    public const HEADER = 'X-App-Version';

    /** The first build with a page for a suspended member (EnsureNotSuspended). */
    public const SAYS_SUSPENDED = '0.14.0';

    /** The first build with support's conversations in the Inbox (until HAS_BELL), and codes that say what they confirm. */
    public const SUPPORT_IN_INBOX = '0.18.0';

    public const ASKS_FOR_CONFIRM_CODES = '0.18.0';

    public const ASKS_FOR_PASSWORD = '0.18.0';

    public const BRANDS_HAVE_SOCIALS = '0.18.0';

    public const SAVES_BRANDS = '0.18.0';

    /** The first build with the bell on Home and support on a page of its own again. */
    public const HAS_BELL = '0.19.0';

    /** The first build with the list "Now": older ones look for a visit that has begun under Upcoming. */
    public const HAS_NOW = '0.21.0';

    /** The first build whose form asks a brand for its social media profiles, and which asks again with that form. */
    public const BRANDS_ASK_LIKE_CREATORS = '0.24.0';

    /** An iPhone build that says it is older than that; never the website, which says nothing. */
    public static function isBefore(Request $request, string $version): bool
    {
        return $request->hasHeader(self::HEADER) && ! self::atLeast($request, $version);
    }

    /** An older build, without the header, is below every version. */
    public static function atLeast(Request $request, string $version): bool
    {
        preg_match('/^\d+(\.\d+)*/', (string) $request->header(self::HEADER), $build);

        return version_compare($build[0] ?? '0', $version, '>=');
    }
}
