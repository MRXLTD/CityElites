<?php

namespace App\Console\Commands;

use App\Domain\Words\Places;
use App\Models\User;
use Illuminate\Console\Command;

/** Pictures of where each text stands, for Admin → Texts, out of what a walk through the pages wrote down. */
class PlaceWords extends Command
{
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
                foreach ($p['words'] as $w) {
                    // 71 is a navigation bar, 40 the tab bar's buttons' parent: whoever sees it is in.
                    if (($w['id'] ?? '') === 'page-title' || ($w['type'] === 71 && $title === '')) {
                        $title = $w['texts'][0];
                    }
                    if (in_array('Inbox', $w['texts'], true)) {
                        $guest = false;
                    }
                    foreach ($w['texts'] as $text) {
                        $words[] = ['text' => $text, 'how' => 'seen', 'box' => array_map(fn ($n) => (int) round($n), $w['box'])];
                    }
                }
                $pages[] = ['picture' => $picture, 'view' => 'iphone', 'side' => $guest && str_starts_with(basename($picture), '0') ? 'guest' : $side, 'title' => $title, 'path' => '', 'width' => (int) $p['width'], 'height' => (int) $p['height'], 'words' => $words];
            }
        }

        return $pages;
    }
}
