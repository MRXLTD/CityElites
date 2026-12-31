<?php

namespace App\Domain\Identity;

use App\Models\InfluencerProfile;

/**
 * The languages a creator makes content in, chosen from this list (user decision
 * 2026-12-30; they were free text before). By their two-letter codes; who has not
 * said counts for every language.
 */
final class Languages
{
    public const MAX = 8;

    /** code => name, by name. */
    public const NAMES = [
        'ar' => 'Arabic', 'hy' => 'Armenian', 'az' => 'Azerbaijani', 'eu' => 'Basque', 'be' => 'Belarusian', 'bn' => 'Bengali',
        'bs' => 'Bosnian', 'bg' => 'Bulgarian', 'ca' => 'Catalan', 'zh' => 'Chinese', 'hr' => 'Croatian', 'cs' => 'Czech',
        'da' => 'Danish', 'nl' => 'Dutch', 'en' => 'English', 'et' => 'Estonian', 'fi' => 'Finnish', 'fr' => 'French',
        'gl' => 'Galician', 'ka' => 'Georgian', 'de' => 'German', 'el' => 'Greek', 'he' => 'Hebrew', 'hi' => 'Hindi',
        'hu' => 'Hungarian', 'is' => 'Icelandic', 'id' => 'Indonesian', 'ga' => 'Irish', 'it' => 'Italian', 'ja' => 'Japanese',
        'kk' => 'Kazakh', 'ko' => 'Korean', 'lv' => 'Latvian', 'lt' => 'Lithuanian', 'lb' => 'Luxembourgish', 'mk' => 'Macedonian',
        'ms' => 'Malay', 'mt' => 'Maltese', 'no' => 'Norwegian', 'fa' => 'Persian', 'pl' => 'Polish', 'pt' => 'Portuguese',
        'ro' => 'Romanian', 'ru' => 'Russian', 'sr' => 'Serbian', 'sk' => 'Slovak', 'sl' => 'Slovenian', 'es' => 'Spanish',
        'sw' => 'Swahili', 'sv' => 'Swedish', 'tl' => 'Tagalog', 'ta' => 'Tamil', 'th' => 'Thai', 'tr' => 'Turkish',
        'uk' => 'Ukrainian', 'ur' => 'Urdu', 'uz' => 'Uzbek', 'vi' => 'Vietnamese', 'cy' => 'Welsh',
    ];

    /** @return list<array{code: string, name: string}> */
    public static function choices(): array
    {
        return array_map(fn (string $code, string $name) => ['code' => $code, 'name' => w($name)], array_keys(self::NAMES), self::NAMES);
    }

    /** @return list<string> their codes, in the order they were chosen */
    public static function of(?InfluencerProfile $profile): array
    {
        return array_values(array_filter((array) ($profile?->languages ?? []), fn ($code) => isset(self::NAMES[$code])));
    }

    /** "English, Latvian"; null when they have not said. */
    public static function words(?InfluencerProfile $profile): ?string
    {
        return self::named(self::of($profile));
    }

    /** Kept in words, in English, by brands (About): "English, Latvian". @param list<string> $codes */
    public static function written(array $codes): ?string
    {
        return implode(', ', array_map(fn (string $code) => self::NAMES[$code], $codes)) ?: null;
    }

    /** @param list<string> $codes */
    public static function named(array $codes): ?string
    {
        return implode(', ', array_map(fn (string $code) => w(self::NAMES[$code]), $codes)) ?: null;
    }

    /** What somebody typed once, as codes: "English, Latvian and a little Spanish". @return list<string> */
    public static function read(string $text): array
    {
        $found = [];
        foreach (self::NAMES as $code => $name) {
            $at = mb_stripos($text, $name);
            if ($at !== false) {
                $found[$code] = $at;
            }
        }
        asort($found);

        return array_slice(array_keys($found), 0, self::MAX);
    }

    /** Codes with their names, for an invitation. @param list<string>|null $codes @return list<array{code: string, name: string}> */
    public static function shown(?array $codes): array
    {
        return array_values(array_map(fn (string $code) => ['code' => $code, 'name' => w(self::NAMES[$code])], array_filter($codes ?? [], fn ($code) => isset(self::NAMES[$code]))));
    }
}
