<?php

namespace App\Domain\Social;

class Handle
{
    private const PATTERNS = [
        'instagram' => '/^[a-z0-9._]{1,30}$/',
        'tiktok' => '/^[a-z0-9._]{1,24}$/',
        'youtube' => '/^[a-z0-9._-]{3,30}$/',
        'facebook' => '/^[a-z0-9.]{5,50}$/',
        'x' => '/^[a-z0-9_]{1,15}$/',
    ];

    /** Lower-cased handle without @, or null when it cannot be a real one (never fetched). */
    public static function normalize(string $platform, string $username): ?string
    {
        $h = strtolower(ltrim(trim($username), '@'));
        $pattern = self::PATTERNS[$platform] ?? null;

        return $pattern && preg_match($pattern, $h) ? $h : null;
    }
}
