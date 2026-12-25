<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Which build of the iPhone app is asking: 0.14.0 and later say so with every request. */
final class AppVersion
{
    public const HEADER = 'X-App-Version';

    /** The first build with a page for a suspended member (EnsureNotSuspended). */
    public const SAYS_SUSPENDED = '0.14.0';

    /** An older build, without the header, is below every version. */
    public static function atLeast(Request $request, string $version): bool
    {
        preg_match('/^\d+(\.\d+)*/', (string) $request->header(self::HEADER), $build);

        return version_compare($build[0] ?? '0', $version, '>=');
    }
}
