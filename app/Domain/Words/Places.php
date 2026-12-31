<?php

namespace App\Domain\Words;

use Illuminate\Support\Facades\File;

/**
 * Where members see each text: pictures of the website and the iPhone app with
 * a box around it, for the admin's Texts (user decision 2026-12-31). A walk
 * through every page writes down what stands where (`WORDS=<folder> bin/browse …`,
 * the iPhone's journeys the same as `words-*.txt`); `words:places` finds out
 * which of our texts they are and keeps as few pictures as show them all.
 *
 * @phpstan-type Page array{picture: string, view: string, side: string, title: string, path: string, width: int, height: int, words: list<array{text: string, how: string, box: list<int>}>}
 */
final class Places
{
    /** The kinds of pictures, as the admin reads them. */
    public const VIEWS = ['iphone' => 'iPhone app', 'phone' => 'Website on a phone', 'desktop' => 'Website on a computer'];

    public const SIDES = ['creator' => 'Creators', 'brand' => 'Brands', 'guest' => 'Before the login'];

    /** So many different pages for one text in each kind of picture. */
    private const EACH = 4;

    /** @var array<string, array{pictures: array<string, array{side: string, title: string, width: int, height: int}>, texts: array<string, list<array{0: string, 1: list<int>, 2: string}>>, groups: array<string, string>}> */
    private static array $read = [];

    public static function folder(string $view = ''): string
    {
        return storage_path('app/word-places'.($view === '' ? '' : '/'.$view));
    }

    /**
     * The pictures of one text, by kind.
     *
     * @return array<string, list<array{view: string, picture: string, caption: string, width: int, height: int, box: list<int>|null, spoken: bool}>>
     */
    public static function of(string $id, string $group = ''): array
    {
        $found = [];
        foreach (array_keys(self::VIEWS) as $view) {
            $kept = self::kept($view);
            $places = $kept['texts'][$id] ?? [];
            // Never caught: at least the page it belongs to, without a box.
            if ($places === [] && isset($kept['groups'][$group])) {
                $places = [[$kept['groups'][$group], null, 'near']];
            }
            foreach ($places as [$picture, $box, $how]) {
                $p = $kept['pictures'][$picture] ?? null;
                if ($p !== null) {
                    $found[$view][] = ['view' => $view, 'picture' => $picture, 'caption' => implode(' · ', array_filter([self::SIDES[$p['side']] ?? '', $p['title']])), 'width' => $p['width'], 'height' => $p['height'], 'box' => $box, 'spoken' => $how === 'spoken'];
                }
            }
        }
        // A picture of the page alone is only worth showing when no other kind has the text itself.
        $real = array_filter($found, fn (array $of) => $of[0]['box'] !== null);

        return $real !== [] ? $real : $found;
    }

    /** @return array{pictures: array<string, mixed>, texts: array<string, mixed>, groups: array<string, string>} */
    private static function kept(string $view): array
    {
        return self::$read[$view] ??= (array) json_decode((string) @file_get_contents(self::folder($view).'/places.json'), true) + ['pictures' => [], 'texts' => [], 'groups' => []];
    }

    /**
     * Keeps what a walk has written down, in place of the last one of its kinds.
     *
     * @param  list<Page>  $pages
     * @return array<string, array{pictures: int, texts: int}> by kind
     */
    public static function keep(array $pages, string $from): array
    {
        $done = [];
        $matcher = new PlaceMatcher;
        $pages = array_values(array_filter(array_map(fn (array $page) => self::readable($page, $from), $pages)));
        foreach (collect($pages)->groupBy('view') as $view => $of) {
            [$chosen, $texts] = self::choose($matcher, $of->all());
            $new = self::folder($view.'.new');
            File::deleteDirectory($new);
            File::ensureDirectoryExists($new);
            $pictures = [];
            foreach ($chosen as $page) {
                self::copy($from.'/'.$page['picture'], $new.'/'.($name = self::name($page)).'.webp', $view === 'desktop' ? 1280 : 780);
                $pictures[$name] = ['side' => $page['side'], 'title' => $page['title'], 'width' => $page['width'], 'height' => $page['height']];
            }
            file_put_contents($new.'/places.json', json_encode(['pictures' => $pictures, 'texts' => $texts, 'groups' => self::groups($texts)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            File::deleteDirectory(self::folder($view));
            File::moveDirectory($new, self::folder($view));
            unset(self::$read[$view]);
            $done[$view] = ['pictures' => count($pictures), 'texts' => count($texts)];
        }

        return $done;
    }

    /**
     * The page without boxes that have nothing in them; null when it had moved on before its picture was taken.
     *
     * @param  Page  $page
     * @return Page|null
     */
    private static function readable(array $page, string $from): ?array
    {
        $image = imagecreatefromstring((string) file_get_contents($from.'/'.$page['picture']));
        $words = array_values(array_filter($page['words'], fn (array $word) => $word['how'] !== 'seen' || self::written($image, imagesx($image) / $page['width'], $word['box'])));

        if (count($page['words']) !== count($words) && $page['view'] !== 'iphone') {
            return null;
        }
        // The two halves of the logo are no texts of their own ("City" is a field's name too).
        $name = preg_split('/\s+/', mb_strtolower((string) config('app.name'))) ?: [];
        $logo = fn (array $word) => count($name) > 1 && in_array(mb_strtolower($word['text']), $name, true) && count(array_unique(array_map(
            fn (array $other) => mb_strtolower($other['text']),
            array_filter($words, fn (array $other) => abs($other['box'][1] - $word['box'][1]) < 4 && in_array(mb_strtolower($other['text']), $name, true)),
        ))) === count($name);

        return ['words' => array_values(array_filter($words, fn (array $word) => ! $logo($word)))] + $page;
    }

    /** Whether there is light and dark in a box, as letters have. @param list<int> $box */
    private static function written(\GdImage $image, float $scale, array $box): bool
    {
        [$dark, $light] = [255, 0];
        for ($i = 0; $i < 60 * 16; $i++) {
            $x = (int) (($box[0] + $box[2] * ($i % 60 + 0.5) / 60) * $scale);
            $y = (int) (($box[1] + $box[3] * (intdiv($i, 60) + 0.5) / 16) * $scale);
            if ($x < 0 || $y < 0 || $x >= imagesx($image) || $y >= imagesy($image)) {
                continue;
            }
            $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));
            $here = (int) (($colour['red'] * 3 + $colour['green'] * 6 + $colour['blue']) / 10);
            [$dark, $light] = [min($dark, $here), max($light, $here)];
            if ($light - $dark >= 25) {
                return true;
            }
        }

        return false;
    }

    /**
     * As few pictures as show every text, on up to EACH different pages.
     *
     * @param  list<Page>  $pages
     * @return array{0: list<Page>, 1: array<string, list<array{0: string, 1: list<int>, 2: string}>>}
     */
    private static function choose(PlaceMatcher $matcher, array $pages): array
    {
        $on = [];
        foreach ($pages as $n => $page) {
            // Seen comes before what is only read aloud, and a small box before a large one around it.
            usort($page['words'], fn (array $a, array $b) => [$a['how'] !== 'seen', $a['box'][2] * $a['box'][3]] <=> [$b['how'] !== 'seen', $b['box'][2] * $b['box'][3]]);
            foreach ($page['words'] as $word) {
                foreach ($matcher->ids($word['text'], $word['how'] === 'spoken') as $id) {
                    $on[$n][$id] ??= ['how' => $word['how'], 'box' => $word['box']];
                }
            }
        }
        $key = fn (array $p) => $p['side'].'|'.preg_replace('~/[A-Z]{5}\b~', '/…', $p['path']).'|'.$p['title'];
        $texts = $has = $chosen = [];
        while (true) {
            $best = null;
            $most = 3;
            foreach ($on as $n => $ids) {
                $worth = 0;
                foreach ($ids as $id => $at) {
                    $n2 = count($has[$id] ?? []);
                    $worth += $n2 >= self::EACH || isset($has[$id][$key($pages[$n])]) ? 0 : [$at['how'] === 'seen' ? 12 : 6, 2, 1, 0][min(3, $n2)];
                }
                if ($worth > $most) {
                    [$best, $most] = [$n, $worth];
                }
            }
            if ($best === null) {
                break;
            }
            $chosen[] = $pages[$best];
            foreach ($on[$best] as $id => $at) {
                if (count($has[$id] ?? []) < self::EACH && ! isset($has[$id][$key($pages[$best])])) {
                    $has[$id][$key($pages[$best])] = true;
                    $texts[$id][] = [self::name($pages[$best]), $at['box'], $at['how']];
                }
            }
            unset($on[$best]);
        }
        foreach ($texts as $id => $places) {
            usort($places, fn (array $a, array $b) => ($a[2] !== 'seen') <=> ($b[2] !== 'seen'));
            $texts[$id] = $places;
        }

        return [$chosen, $texts];
    }

    /** For each of the admin's groups of texts the picture with most of them. @param array<string, list<array{0: string, 1: list<int>, 2: string}>> $texts @return array<string, string> */
    private static function groups(array $texts): array
    {
        $best = [];
        foreach (['site', 'app'] as $part) {
            foreach (Catalogue::groups()[$part] as $key => $group) {
                $count = [];
                foreach ($group['ids'] as $id) {
                    foreach ($texts[$id] ?? [] as [$picture]) {
                        $count[$picture] = ($count[$picture] ?? 0) + 1;
                    }
                }
                if ($count !== [] && ! in_array($key, ['common', 'iphone', 'niches'], true)) {
                    arsort($count);
                    $best["$part.$key"] = (string) array_key_first($count);
                }
            }
        }

        return $best;
    }

    /** Both journeys have a "01-login". @param Page $page */
    private static function name(array $page): string
    {
        return str_replace(['journey-', '/', ' '], ['', '-', '-'], (string) preg_replace('/\.\w+$/', '', $page['picture']));
    }

    private static function copy(string $from, string $to, int $width): void
    {
        $image = imagecreatefromstring((string) file_get_contents($from));
        if (imagesx($image) > $width) {
            $image = imagescale($image, $width);
        }
        imagewebp($image, $to, 78);
    }
}
