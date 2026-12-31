<?php

namespace App\Console\Commands;

use App\Domain\Words\Places;
use App\Models\User;
use Illuminate\Console\Command;

/** Pictures of where each text stands, for Admin → Texts, out of what a walk through the pages wrote down. */
class PlaceWords extends Command
{
    /** XCUIElement.ElementType */
    private const KEY = 20;

    private const TAB_BAR = 22;

    private const IMAGE = 43;

    private const TEXT = 48;

    private const NAVIGATION_BAR = 71;

    protected $signature = 'words:places {folder : from WORDS=<folder> bin/browse, or a journey-* artifact of the iPhone app} {--iphone : it is the iPhone app\'s}';

    protected $description = 'Keep pictures of where each text appears';

    public function handle(): int
    {
        ini_set('memory_limit', '1G');
        $folder = rtrim((string) $this->argument('folder'), '/');
        $pages = $this->option('iphone') ? $this->iphone($folder) : $this->web($folder);
        if ($pages === []) {
            $this->error('Nothing was written down there.');

            return self::FAILURE;
        }
        foreach (Places::keep($pages, $folder) as $view => $n) {
            $this->info(Places::VIEWS[$view].": {$n['texts']} texts on {$n['pictures']} pictures");
        }

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>> */
    private function web(string $folder): array
    {
        $pages = [];
        foreach (glob("$folder/*.json") ?: [] as $file) {
            $p = json_decode((string) file_get_contents($file), true);
            $pages[] = ['view' => $p['width'] < 600 ? 'phone' : 'desktop', 'side' => $p['side'] === 'influencer' ? 'creator' : $p['side'], 'title' => self::title($p)] + $p;
        }

        return $pages;
    }

    /** What the page is, not whose it was during the walk. @param array{path: string, title: string, drawer?: bool} $p */
    private static function title(array $p): string
    {
        $parts = explode('/', trim($p['path'], '/'));
        $page = match (true) {
            $p['path'] === '/' => 'Home',
            in_array($parts[0], ['bookings', 'requests'], true) && isset($parts[1]) => 'A booking',
            $parts[0] === 'past' => 'A past booking',
            in_array($parts[0], ['invitations', 'discover'], true) && preg_match('/^E[A-Z]{4}$/', $parts[1] ?? '') === 1 => isset($parts[2]) ? 'Edit invitation' : 'An invitation',
            $parts[0] === 'inbox' && isset($parts[1]) => 'A conversation',
            count($parts) === 1 && ! in_array($parts[0], User::reservedUsernames(), true) => 'A profile',
            default => null,
        };

        return $page === null ? $p['title'] : $page.(($p['drawer'] ?? false) && $p['title'] !== '' ? ', '.$p['title'] : '');
    }

    /** One folder per side: journey-Creator and journey-Brand. @return list<array<string, mixed>> */
    private function iphone(string $folder): array
    {
        $pages = [];
        foreach (['Creator' => 'creator', 'Brand' => 'brand'] as $name => $side) {
            foreach (glob("$folder/journey-$name/words-*.txt") ?: [] as $file) {
                $picture = "journey-$name/".substr(basename($file, '.txt'), 6).'.png';
                $p = json_decode((string) file_get_contents($file), true);
                if (! is_array($p) || ! is_file("$folder/$picture") || str_contains($picture, '99-failed')) {
                    continue;
                }
                $words = [];
                $title = '';
                $guest = true;
                $seen = self::uncovered($p['words'], $p['width'] * $p['height']);
                foreach ($p['words'] as $n => $w) {
                    // Whoever sees the menu is in.
                    if (($w['id'] ?? '') === 'page-title' || ($w['type'] === self::NAVIGATION_BAR && $title === '')) {
                        $title = $w['texts'][0];
                    }
                    if (in_array('Inbox', $w['texts'], true)) {
                        $guest = false;
                    }
                    foreach (isset($seen[$n]) ? $w['texts'] : [] as $text) {
                        $words[] = ['text' => $text, 'how' => 'seen', 'box' => array_map(fn ($n) => (int) round($n), $w['box'])];
                    }
                }
                $pages[] = ['picture' => $picture, 'view' => 'iphone', 'side' => $guest && str_starts_with(basename($picture), '0') ? 'guest' : $side, 'title' => $title, 'path' => '', 'width' => (int) $p['width'], 'height' => (int) $p['height'], 'words' => $words];
            }
        }

        return $pages;
    }

    /**
     * iOS also lists what lies below the bars, the names of its own symbols and the whole screen.
     *
     * @param  list<array{texts: list<string>, type: int, id: string, box: list<float>}>  $words
     * @return array<int, true>
     */
    private static function uncovered(array $words, float $screen): array
    {
        $bars = array_filter($words, fn (array $w) => in_array($w['type'], [self::NAVIGATION_BAR, self::TAB_BAR], true));
        $on = function (array $a, array $b): float {
            $wide = min($a[0] + $a[2], $b[0] + $b[2]) - max($a[0], $b[0]);
            $high = min($a[1] + $a[3], $b[1] + $b[3]) - max($a[1], $b[1]);

            return $wide > 0 && $high > 0 ? $wide * $high / max(1, $a[2] * $a[3]) : 0;
        };
        $keys = min([INF, ...array_map(fn (array $w) => $w['box'][1], array_filter($words, fn (array $w) => $w['type'] === self::KEY))]);
        $seen = [];
        foreach ($words as $n => $w) {
            $box = $w['box'];
            // The clock's line; the keyboard and what it covers; symbols; what is as large as the page.
            if ($box[1] < 50 || $box[1] + $box[3] > $keys || $box[2] * $box[3] > $screen / 3 || ($w['type'] === self::IMAGE && $w['id'] !== '')) {
                continue;
            }
            foreach ($bars as $at => $bar) {
                // A bar's own words come after it and lie in it whole.
                $own = $n >= $at && $on($box, $bar['box']) > 0.98;
                if (! $own && $on($box, $bar['box']) > 0) {
                    continue 2;
                }
            }
            // One of two that cut into each other lies over the other, and nobody says which.
            foreach ($words as $m => $other) {
                $most = $m === $n || in_array(self::IMAGE, [$w['type'], $other['type']], true) ? 0 : max($on($box, $other['box']), $on($other['box'], $box));
                if ($most > 0.1 && ($most < 0.9 || ($w['type'] === self::TEXT && $other['type'] === self::TEXT))) {
                    continue 2;
                }
            }
            $seen[$n] = true;
        }

        return $seen;
    }
}
