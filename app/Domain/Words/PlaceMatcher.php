<?php

namespace App\Domain\Words;

/** Finds out which of our texts something on a page is: as it stands, or one with its places filled in. */
final class PlaceMatcher
{
    /** @var array<string, string> */
    private array $plain = [];

    /** @var list<array{id: string, like: string, letters: int, number: bool}> */
    private array $filled = [];

    /** @var array<string, list<string>> */
    private array $known = [];

    public function __construct()
    {
        foreach (Catalogue::all() as $id => $at) {
            $id = (string) $id;
            $text = self::clean(str_replace('{app}', (string) config('app.name'), $id));
            $parts = preg_split('/\{\d+\}/', $text) ?: [];
            if (count($parts) === 1) {
                $this->plain[mb_strtolower($text)] ??= $id;

                continue;
            }
            // "{1}, {2}" would be found everywhere.
            $letters = (int) preg_match_all('/\pL/u', implode('', $parts));
            if ($letters >= 3) {
                $this->filled[] = ['id' => $id, 'like' => '~^'.implode($letters < 12 ? '([^.!?,]{1,28}?)' : '(.{1,80}?)', array_map(fn (string $p) => preg_quote($p, '~'), $parts)).'$~iu', 'letters' => $letters,
                    // "{1} for {2}" is only itself with a number in it, or any title would do; "{1} photos" is about a number.
                    'number' => $letters < 6 || ($letters < 12 && array_filter($at['names'], Numbers::isNumber(...)) !== [])];
            }
        }
        // Of several that fit, the one with most words of its own.
        usort($this->filled, fn (array $a, array $b) => $b['letters'] <=> $a['letters']);
    }

    /** @return list<string> the texts, the whole one first; the parts of a row that is read aloud as one after it */
    public function ids(string $text, bool $spoken = false): array
    {
        $text = self::clean($text);

        return $this->known[($spoken ? '~' : '').$text] ??= $this->look($text, $spoken);
    }

    /** @return list<string> */
    private function look(string $text, bool $spoken): array
    {
        if ($text === '' || mb_strlen($text) > 900) {
            return [];
        }
        $parts = array_map(self::clean(...), preg_split($spoken ? '/, | · /u' : '/ · /u', $text) ?: []);
        $plain = array_filter($parts, fn (string $part) => isset($this->plain[mb_strtolower($part)]));
        // "Your content, Everything creators delivered" is two texts, not one that ends in "delivered".
        if ((isset($this->plain[mb_strtolower($text)]) || count($plain) < count($parts)) && ($whole = $this->one($text)) !== null) {
            return [$whole];
        }
        $found = [];
        foreach ($parts as $part) {
            if ($part !== $text && ($id = $this->one($part)) !== null) {
                $found[$id] = $id;
            }
        }

        return array_map('strval', array_values($found));
    }

    private function one(string $text): ?string
    {
        if (isset($this->plain[$key = mb_strtolower($text)])) {
            return $this->plain[$key];
        }
        foreach ($this->filled as $one) {
            if (preg_match($one['like'], $text, $m) && (! $one['number'] || preg_match('/\d/', implode(' ', array_slice($m, 1))))) {
                return $one['id'];
            }
        }

        return null;
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
