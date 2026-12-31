<?php

namespace App\Domain\Collaboration;

/**
 * What a creator makes, piece by piece: videos, posts and live streams, each on
 * a platform the brand names or on whichever the creator likes (user decision
 * 2026-12-30). No online reviews: Google forbids those given for something free.
 * The words are here alone, both apps show them as they are.
 *
 * @phpstan-type Piece array{platform: string|null, format: string, count: int}
 */
final class Content
{
    public const MAX_COUNT = 10;

    public const PLATFORMS = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'x' => 'X'];

    /** kind => what the brand chooses first. */
    public const KINDS = [
        'videos' => ['Videos', 'Reels, Stories, TikToks, YouTube'],
        'posts' => ['Posts', 'Photos and carousels'],
        'live' => ['Live stream', 'Instagram, TikTok, YouTube, Facebook'],
    ];

    /** Kind and platform ('' = the creator's choice) => format => [in the editor, one, many]. */
    private const FORMATS = [
        'videos' => [
            '' => ['short_video' => ['Short video', 'short video', 'short videos'], 'story' => ['Story', 'Story', 'Stories'], 'long_video' => ['Long video', 'long video', 'long videos']],
            'instagram' => ['reel' => ['Reel', 'Reel', 'Reels'], 'story' => ['Story', 'Story', 'Stories']],
            'tiktok' => ['video' => ['Video', 'TikTok', 'TikToks'], 'story' => ['Story', 'TikTok Story', 'TikTok Stories']],
            'youtube' => ['short' => ['Short', 'YouTube Short', 'YouTube Shorts'], 'video' => ['Video', 'YouTube video', 'YouTube videos']],
            'facebook' => ['reel' => ['Reel', 'Facebook Reel', 'Facebook Reels'], 'story' => ['Story', 'Facebook Story', 'Facebook Stories']],
            'x' => ['video' => ['Video', 'video on X', 'videos on X']],
        ],
        'posts' => [
            '' => ['photo' => ['Photo', 'photo', 'photos'], 'carousel' => ['Carousel', 'carousel', 'carousels']],
            'instagram' => ['photo' => ['Photo', 'Instagram photo', 'Instagram photos'], 'carousel' => ['Carousel', 'Instagram carousel', 'Instagram carousels']],
            'tiktok' => ['carousel' => ['Photo carousel', 'TikTok carousel', 'TikTok carousels']],
            'facebook' => ['photo' => ['Photo', 'Facebook photo', 'Facebook photos'], 'carousel' => ['Album', 'Facebook album', 'Facebook albums']],
            'x' => ['photo' => ['Post', 'post on X', 'posts on X']],
        ],
        'live' => [
            '' => ['live' => ['Live stream', 'live stream', 'live streams']],
            'instagram' => ['live' => ['Live stream', 'Instagram Live', 'Instagram Lives']],
            'tiktok' => ['live' => ['Live stream', 'TikTok LIVE', 'TikTok LIVEs']],
            'youtube' => ['live' => ['Live stream', 'YouTube live stream', 'YouTube live streams']],
            'facebook' => ['live' => ['Live stream', 'Facebook Live', 'Facebook Lives']],
        ],
    ];

    /**
     * For the editor: the kinds, the platforms each can be on and the formats there.
     *
     * @return list<array{kind: string, label: string, hint: string, choices: list<array{platform: string|null, label: string, formats: list<array{format: string, label: string}>}>}>
     */
    public static function catalogue(): array
    {
        $kinds = [];
        foreach (self::KINDS as $kind => [$label, $hint]) {
            $choices = [];
            foreach (self::FORMATS[$kind] as $platform => $formats) {
                $choices[] = [
                    'platform' => $platform === '' ? null : $platform,
                    'label' => $platform === '' ? w('Creator’s choice') : self::PLATFORMS[$platform],
                    'formats' => array_map(fn (string $f, array $words) => ['format' => $f, 'label' => w($words[0])], array_keys($formats), array_values($formats)),
                ];
            }
            $kinds[] = ['kind' => $kind, 'label' => w($label), 'hint' => w($hint), 'choices' => $choices];
        }

        return $kinds;
    }

    public static function kindOf(?string $platform, string $format): ?string
    {
        foreach (self::FORMATS as $kind => $platforms) {
            if (isset($platforms[(string) $platform][$format])) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Known pieces only, each once, in the catalogue's order.
     *
     * @param  array<int, mixed>|null  $input
     * @return list<Piece>
     */
    public static function from(?array $input): array
    {
        $counts = [];
        foreach ($input ?? [] as $piece) {
            $platform = is_array($piece) ? (string) ($piece['platform'] ?? '') : '';
            $format = is_array($piece) ? (string) ($piece['format'] ?? '') : '';
            if (self::kindOf($platform, $format) !== null && (int) ($piece['count'] ?? 0) > 0) {
                $counts[$platform][$format] = min(self::MAX_COUNT, (int) $piece['count']);
            }
        }
        $pieces = [];
        foreach (self::FORMATS as $platforms) {
            foreach ($platforms as $platform => $formats) {
                foreach (array_keys($formats) as $format) {
                    if (isset($counts[$platform][$format])) {
                        $pieces[] = ['platform' => $platform === '' ? null : $platform, 'format' => $format, 'count' => $counts[$platform][$format]];
                    }
                }
            }
        }

        return $pieces;
    }

    /** The platforms a creator has to be on. @param list<Piece>|null $pieces @return list<string> */
    public static function platforms(?array $pieces): array
    {
        return array_values(array_unique(array_filter(array_column($pieces ?? [], 'platform'))));
    }

    /** "3 Stories" @param Piece $piece */
    public static function words(array $piece): string
    {
        $kind = self::kindOf($piece['platform'], $piece['format']);
        [, $one, $many] = $kind === null ? ['', 'piece', 'pieces'] : self::FORMATS[$kind][(string) $piece['platform']][$piece['format']];

        // The number stands in the text: another language may put it elsewhere.
        return (int) $piece['count'] === 1 ? w('1 '.$one) : w('{count} '.$many, ['count' => (int) $piece['count']]);
    }

    /** "1 Reel, 3 Stories"; null when nothing is asked for. @param list<Piece>|null $pieces */
    public static function summary(?array $pieces): ?string
    {
        return implode(', ', array_map(self::words(...), $pieces ?? [])) ?: null;
    }

    /**
     * As the apps list them.
     *
     * @param  list<Piece>|null  $pieces
     * @return list<array{kind: string, platform: string|null, platform_label: string|null, format: string, count: int, label: string}>
     */
    public static function shown(?array $pieces): array
    {
        return array_map(fn (array $p) => [
            'kind' => (string) self::kindOf($p['platform'], $p['format']),
            'platform' => $p['platform'] === null ? null : (string) $p['platform'],
            'platform_label' => $p['platform'] === null ? null : self::PLATFORMS[$p['platform']],
            'format' => (string) $p['format'],
            'count' => (int) $p['count'],
            'label' => self::words($p),
        ], self::from($pieces));
    }
}
