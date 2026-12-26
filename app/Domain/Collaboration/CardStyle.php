<?php

namespace App\Domain\Collaboration;

use App\Models\User;

/**
 * The member card's finishes and shimmers, unlocked by status (user decision
 * 2026-12-18). Each status keeps everything below it; City Elite alone has
 * Black, Gold and Platinum. A member's pick is kept when their status drops,
 * and shown again once they are back: until then the card falls back to
 * Electric (`standard` in the data) and Matte. Names match clients/packages/tokens/src/cardFinishes.ts.
 */
final class CardStyle
{
    /** @var array<string, list<string>> status => finishes it adds */
    public const FINISHES = [
        'member' => ['standard'],
        'insider' => ['rose', 'desert', 'glacier'],
        'club' => ['emerald', 'bordeaux', 'sapphire'],
        'city_elite' => ['black', 'gold', 'platinum'],
    ];

    /** @var array<string, list<string>> status => shimmers it adds */
    public const SHIMMERS = [
        'member' => ['matte'],
        'insider' => ['sheen'],
        'club' => ['holo'],
        'city_elite' => ['glitter'],
    ];

    public const LABELS = [
        'standard' => 'Electric', 'rose' => 'Rose gold', 'desert' => 'Desert', 'glacier' => 'Glacier',
        'emerald' => 'Emerald', 'bordeaux' => 'Bordeaux', 'sapphire' => 'Sapphire',
        'black' => 'Black', 'gold' => 'Gold', 'platinum' => 'Platinum',
        'matte' => 'Matte', 'sheen' => 'Sheen', 'holo' => 'Holo', 'glitter' => 'Glitter',
    ];

    public const DEFAULT_FINISH = 'standard';

    public const DEFAULT_SHIMMER = 'matte';

    /** @return list<string> */
    public static function finishesFor(string $status): array
    {
        return self::upTo(self::FINISHES, $status);
    }

    /** @return list<string> */
    public static function shimmersFor(string $status): array
    {
        return self::upTo(self::SHIMMERS, $status);
    }

    /** The status that unlocks a finish or shimmer. */
    public static function statusFor(string $name): ?string
    {
        foreach ([self::FINISHES, self::SHIMMERS] as $map) {
            foreach ($map as $status => $names) {
                if (in_array($name, $names, true)) {
                    return $status;
                }
            }
        }

        return null;
    }

    /** @return array{finish: string, shimmer: string} what the card shows now */
    public static function shown(User $user, string $status): array
    {
        $finish = (string) ($user->card_finish ?: self::DEFAULT_FINISH);
        $shimmer = (string) ($user->card_shimmer ?: self::DEFAULT_SHIMMER);

        return [
            'finish' => in_array($finish, self::finishesFor($status), true) ? $finish : self::DEFAULT_FINISH,
            'shimmer' => in_array($shimmer, self::shimmersFor($status), true) ? $shimmer : self::DEFAULT_SHIMMER,
        ];
    }

    /**
     * @param  array<string, list<string>>  $map
     * @return list<string>
     */
    private static function upTo(array $map, string $status): array
    {
        $out = [];
        foreach ($map as $s => $names) {
            array_push($out, ...$names);
            if ($s === $status) {
                break;
            }
        }

        return $out;
    }
}
