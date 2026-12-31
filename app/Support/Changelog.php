<?php

namespace App\Support;

/** CHANGELOG.md as the admin shows it (user decision 2026-12-31): the newest version first, every line under what it is. */
final class Changelog
{
    /** kind => the colour of its label */
    public const KINDS = ['Added' => 'success', 'Changed' => 'warning', 'Fixed' => 'info', 'Removed' => ''];

    /**
     * What stands before the first version has no number yet.
     *
     * @return list<array{version: string|null, date: string|null, title: string, about: string, kinds: array<string, list<string>>}>
     */
    public static function versions(?string $text = null): array
    {
        $versions = [];
        $at = -1;
        $kind = null;
        foreach (explode("\n", $text ?? (string) file_get_contents(base_path('CHANGELOG.md'))) as $line) {
            $line = trim($line);
            if (preg_match('/^## (\S+)$/', $line, $m)) {
                $versions[++$at] = ['version' => $m[1], 'date' => null, 'title' => '', 'about' => '', 'kinds' => []];
                $kind = null;
            } elseif (preg_match('/^### (\S+)$/', $line, $m)) {
                if ($at < 0) {
                    $versions[++$at] = ['version' => null, 'date' => null, 'title' => '', 'about' => '', 'kinds' => []];
                }
                $kind = $m[1];
            } elseif ($at < 0 || $line === '') {
                continue; // what the file says about itself
            } elseif (str_starts_with($line, '- ')) {
                $versions[$at]['kinds'][$kind ?? ''][] = substr($line, 2);
            } elseif ($kind === null && preg_match('/^(\d\d\.\d\d\.\d{4}) · (.+)$/u', $line, $m)) {
                [, $versions[$at]['date'], $versions[$at]['title']] = $m;
            } elseif ($kind === null) {
                $versions[$at]['about'] = trim($versions[$at]['about'].' '.$line);
            }
        }

        return $versions;
    }

    /** Only the lines of that kind with those words in them. @param list<array{version: string|null, date: string|null, title: string, about: string, kinds: array<string, list<string>>}> $versions @return list<array{version: string|null, date: string|null, title: string, about: string, kinds: array<string, list<string>>}> */
    public static function only(array $versions, string $kind, string $words): array
    {
        $found = [];
        foreach ($versions as $v) {
            foreach ($v['kinds'] as $k => $lines) {
                $v['kinds'][$k] = $kind !== '' && $k !== $kind ? [] : array_values(array_filter($lines, fn (string $l) => $words === '' || mb_stripos($l, $words) !== false));
            }
            if ($v['kinds'] = array_filter($v['kinds'])) {
                $found[] = $v;
            }
        }

        return $found;
    }
}
