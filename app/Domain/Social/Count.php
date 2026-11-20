<?php

namespace App\Domain\Social;

class Count
{
    /** "154,673,279" / "46.8M" / "1.2K" / "97005676" → int; null when it is not a count. */
    public static function parse(string $text): ?int
    {
        $s = strtoupper(str_replace([',', ' ', "\u{a0}", "\u{202f}"], '', trim($text)));
        if (! preg_match('/^(\d+(?:\.\d+)?)([KMB])?$/', $s, $m)) {
            return null;
        }

        return (int) round((float) $m[1] * ['' => 1, 'K' => 1e3, 'M' => 1e6, 'B' => 1e9][$m[2] ?? '']);
    }
}
