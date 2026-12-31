<?php

namespace App\Domain\Words;

use App\Models\ContentNiche;

/**
 * Which texts there are, and where they stand. `words:collect` reads them out
 * of the code into resources/words (a test fails when a list is stale); the
 * website's come from en.ts by `npm run texts:build` in clients.
 */
final class Catalogue
{
    /** The website's parts that are pages of the public site: name of its texts => title. */
    public const SITE = [
        'home' => ['Home', 'landing.'], 'how' => ['How it works', 'site.how.'], 'download' => ['Download', 'site.download.'],
        'about' => ['About us', 'site.about.'], 'contact' => ['Contact', 'site.contact.'], 'around' => ['Menu, footer and what every page has', 'site.'],
    ];

    /** Texts of the app that the public site shows too: they are listed with its pages as well. */
    public const ALSO = [
        'home' => ['auth.requestMembership'], 'around' => ['auth.submit', 'legal.eyebrow'],
        'how' => ['card.brand', 'card.cardLabel', 'card.number', 'card.qrLabel', 'card.since', 'tier.member'],
    ];

    /** @var array<string, mixed> */
    private static array $read = [];

    /** @return array<string, string> name => English, as the website was built */
    public static function web(): array
    {
        return self::read('web');
    }

    /** @return array<string, list<string>> original => the files it stands in */
    public static function phone(): array
    {
        return self::read('iphone');
    }

    /** @return array<string, array{names: list<string>, files: list<string>}> original => what it is filled with, and where it stands */
    public static function server(): array
    {
        // The niches are rows of the database, and texts like any other.
        return self::$read['server+'] ??= self::read('server') + ContentNiche::query()->orderBy('sort_order')->pluck('name')
            ->mapWithKeys(fn (string $name) => [$name => ['names' => [], 'files' => ['Models/ContentNiche.php']]])->all();
    }

    /** @return array<mixed> */
    private static function read(string $list): array
    {
        return self::$read[$list] ??= (array) json_decode((string) @file_get_contents(resource_path("words/$list.json")), true);
    }

    /**
     * Every text once, with all the places it stands in.
     *
     * @return array<string, array{names: list<string>, web: list<string>, phone: list<string>, server: list<string>}>
     */
    public static function all(): array
    {
        if (isset(self::$read['all'])) {
            return self::$read['all'];
        }
        $all = [];
        $new = ['names' => [], 'web' => [], 'phone' => [], 'server' => []];
        foreach (self::web() as $name => $text) {
            [$id, $names] = Words::placed($text);
            $all[$id] ??= ['names' => $names] + $new;
            $all[$id]['web'][] = $name;
        }
        foreach (self::server() as $id => $at) {
            $all[$id] ??= ['names' => $at['names']] + $new;
            $all[$id]['server'] = $at['files'];
        }
        foreach (self::phone() as $id => $files) {
            $all[$id] ??= $new;
            $all[$id]['phone'] = $files;
        }

        return self::$read['all'] = $all;
    }

    /**
     * The texts in the order of the admin's pages: part => title => originals.
     *
     * @return array<string, array<string, array{title: string, ids: list<string>}>>
     */
    public static function groups(): array
    {
        if (isset(self::$read['groups'])) {
            return self::$read['groups'];
        }
        $groups = ['site' => [], 'app' => [], 'emails' => [], 'notices' => []];
        $site = self::SITE;
        foreach (self::web() as $name => $text) {
            $id = Words::id($text);
            $page = self::pageOf($name);
            if ($page !== null) {
                $groups['site'][$page] ??= ['title' => $site[$page][0], 'ids' => []];
                $groups['site'][$page]['ids'][$id] = $id;

                continue;
            }
            $area = strtok($name, '.');
            $groups['app'][$area] ??= ['title' => self::title($name), 'ids' => []];
            $groups['app'][$area]['ids'][$id] = $id;
        }
        foreach (self::ALSO as $page => $names) {
            foreach (array_intersect_key(self::web(), array_flip($names)) as $text) {
                $groups['site'][$page]['ids'][Words::id($text)] = Words::id($text);
            }
        }
        $web = [];
        foreach (['site', 'app'] as $part) {
            foreach ($groups[$part] as $group) {
                $web += $group['ids'];
            }
        }
        foreach (self::server() as $id => $at) {
            foreach ($at['files'] as $file) {
                [$part, $key, $title] = self::placeOf($file);
                $groups[$part][$key] ??= ['title' => $title, 'ids' => []];
                $groups[$part][$key]['ids'][$id] = $id;
            }
        }
        foreach (array_diff_key(self::phone(), $web) as $id => $files) {
            $groups['app']['iphone'] ??= ['title' => 'Only in the iPhone app', 'ids' => []];
            $groups['app']['iphone']['ids'][$id] = $id;
        }
        foreach ($groups as $part => $of) {
            if ($part !== 'site') {
                uasort($of, fn ($a, $b) => $a['title'] <=> $b['title']);
            }
            $groups[$part] = array_map(fn ($g) => ['title' => $g['title'], 'ids' => array_map('strval', array_values($g['ids']))], $of);
        }

        return self::$read['groups'] = $groups;
    }

    private static function pageOf(string $name): ?string
    {
        foreach (self::SITE as $key => [, $begins]) {
            if (str_starts_with($name, $begins)) {
                return $key;
            }
        }

        return null;
    }

    /** Where a text of the website stands, for the admin. */
    public static function title(string $name): string
    {
        $page = self::pageOf($name);
        $area = (string) strtok($name, '.');

        return $page !== null ? self::SITE[$page][0] : (self::AREAS[$area] ?? ucfirst(strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $area))));
    }

    /** The same for one text alone: "Home" for the button there that is filed under the login. */
    public static function place(string $name): string
    {
        foreach (self::ALSO as $page => $names) {
            if (in_array($name, $names, true)) {
                return self::SITE[$page][0];
            }
        }

        return self::title($name);
    }

    /** @return array{0: string, 1: string, 2: string} part, key and title of a server file */
    public static function placeOf(string $file): array
    {
        if (isset(Samples::NAMES[$name = basename($file, '.php')])) {
            return ['emails', strtolower($name), Samples::NAMES[$name][0]];
        }

        return match (true) {
            str_contains($file, 'emails/') || str_starts_with($file, 'Mail/') => ['emails', 'all', 'What every email has'],
            str_contains($file, 'NotifyParties') || str_contains($file, 'Reminders') || str_contains($file, 'NewInvitations') => ['notices', 'bookings', 'About bookings'],
            str_contains($file, 'Billing/') => ['notices', 'plans', 'About plans'],
            str_contains($file, 'Notices/') || str_contains($file, 'AppNotification') => ['notices', 'kinds', 'Kinds of notices, and what waits'],
            str_contains($file, 'ContentNiche') => ['app', 'niches', 'Niches'],
            str_contains($file, 'lang/') => ['notices', 'forms', 'Forms: what is wrong in a field'],
            default => ['notices', 'answers', 'Answers and names the server gives'],
        };
    }

    private const AREAS = ['auth' => 'Login', 'activate' => 'Activate your card', 'nav' => 'Menu', 'common' => 'Used everywhere', 'house' => 'Brands’ pages', 'tier' => 'Statuses', 'app' => 'While it loads'];
}
