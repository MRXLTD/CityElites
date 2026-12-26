<?php

namespace App\Domain\Site;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The website's texts, page by page (user decision 2026-12-25: the admin
 * writes them). The originals are the web app's own, kept in
 * resources/site/texts.json; what an admin changed lies in one row of
 * `site_texts` and travels inside the page, where the app reads it.
 */
final class SiteWords
{
    /** Page => the beginning of its texts' names. */
    public const PAGES = [
        'home' => ['Home', 'landing.'],
        'how' => ['How it works', 'site.how.'],
        'download' => ['Download', 'site.download.'],
        'about' => ['About us', 'site.about.'],
        'contact' => ['Contact', 'site.contact.'],
        'around' => ['Menu, footer and what every page has', 'site.'],
    ];

    private const KEY = 'website';

    /** @return array<string, string> */
    public static function originals(): array
    {
        return (array) json_decode((string) file_get_contents(resource_path('site/texts.json')), true);
    }

    /** @return array<string, string> name => original, in the order of the page */
    public static function of(string $page): array
    {
        [, $begins] = self::PAGES[$page];
        $others = $page === 'around' ? ['site.how.', 'site.download.', 'site.about.', 'site.contact.'] : [];

        return array_filter(self::originals(), fn (string $name) => str_starts_with($name, $begins) && ! Str::startsWith($name, $others), ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, string> only what an admin wrote anew, and what the app still has */
    public static function changed(): array
    {
        return Cache::rememberForever('site-words', fn () => array_intersect_key(
            (array) json_decode((string) SiteTexts::query()->find(self::KEY)?->body, true),
            self::originals(),
        ));
    }

    /** What is missing or unknown between the braces, in words; null when the text can be used. */
    public static function problem(string $original, string $text): ?string
    {
        $names = function (string $of): array {
            preg_match_all('/\{(\w+)\}/', $of, $m);

            return array_unique($m[1]);
        };
        $unknown = array_diff($names($text), [...$names($original), 'app']);
        $missing = array_diff($names($original), $names($text), ['app']);

        return match (true) {
            $unknown !== [] => 'Nothing is known as {'.reset($unknown).'}.',
            $missing !== [] => 'Keep {'.reset($missing).'}: it is filled in.',
            default => null,
        };
    }

    /** @param array<string, string|null> $texts empty or as it was = the original */
    public static function save(string $page, array $texts, int $by): void
    {
        $changed = self::changed();
        foreach (self::of($page) as $name => $original) {
            $text = trim((string) preg_replace('/\s+/', ' ', (string) ($texts[$name] ?? '')));
            if ($text === '' || $text === $original) {
                unset($changed[$name]);
            } else {
                $changed[$name] = $text;
            }
        }
        $changed === []
            ? SiteTexts::query()->whereKey(self::KEY)->delete()
            : SiteTexts::query()->updateOrCreate(['key' => self::KEY], ['body' => json_encode($changed, JSON_UNESCAPED_UNICODE), 'updated_by' => $by]);
        Cache::forget('site-words');
    }

    /** For the page's head: nothing while every text is the original. */
    public static function tag(): string
    {
        $changed = self::changed();

        return $changed === [] ? '' : '<script type="application/json" id="site-texts">'.json_encode($changed, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE).'</script>';
    }
}
