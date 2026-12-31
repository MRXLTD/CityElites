<?php

namespace App\Domain\Words;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Every text of the app, as an admin wrote it (Admin → Texts, user decision
 * 2026-12-30). A text is known by its English original, wherever it stands: on
 * the website, in the iPhone app or in an email. What is filled in counts by its
 * place: "{name} invited you" is `{1} invited you`. One place of the website
 * can say something else (`@site.how.title`), and a language has a form of its
 * own for some numbers (`Numbers`: `~one~{1} requests`).
 *
 * The server's own texts go through `w()`; the apps get theirs from
 * `WordsController`. English that nobody changed costs nothing.
 */
final class Words
{
    /** @var array<string, array<string, string>> language => original => text */
    private static array $loaded = [];

    /** @var array<string, array{0: string, 1: array<string, mixed>}> what w() said lately => how it was made */
    private static array $said = [];

    private const REMEMBER = 400;

    /** @param array<string, mixed> $vars */
    public static function say(string $text, array $vars = [], ?string $language = null): string
    {
        $written = self::find($text, $language ?? app()->getLocale(), $vars);
        $out = self::fill($written ?? $text, $vars);
        if (count(self::$said) >= self::REMEMBER) {
            self::$said = array_slice(self::$said, self::REMEMBER / 2, null, true);
        }
        self::$said[$out] = [$text, $vars];

        return $out;
    }

    /**
     * The same again for somebody else: a notice is put together by whoever
     * did something, and read by the other side in their own language.
     */
    public static function again(string $said, string $language): string
    {
        if (! isset(self::$said[$said])) {
            return $said;
        }
        [$text, $vars] = self::$said[$said];

        return self::fill(self::find($text, $language, $vars) ?? $text, array_map(fn ($v) => is_string($v) && $v !== $said ? self::again($v, $language) : $v, $vars));
    }

    /** What $work puts together, in this person's language. */
    public static function to(?User $person, callable $work): mixed
    {
        $now = app()->getLocale();
        app()->setLocale(self::of($person));
        try {
            return $work();
        } finally {
            app()->setLocale($now);
        }
    }

    public static function of(?User $person): string
    {
        return Language::orEnglish($person?->language);
    }

    /** A member's language by their address; null for anybody else. */
    public static function ofEmail(string $email): ?string
    {
        $member = User::findByEmail($email);

        return $member === null ? null : self::of($member);
    }

    /** Its English original with places in place of names. */
    public static function id(string $text): string
    {
        return self::placed($text)[0];
    }

    /** @return array{0: string, 1: list<string>} the text with {1}, {2}…, and the names they stand for */
    public static function placed(string $text): array
    {
        $names = [];
        $placed = (string) preg_replace_callback('/\{(\w+)\}/', function (array $m) use (&$names) {
            if (($m[1]) === 'app') {
                return $m[0];
            }
            $at = array_search($m[1], $names, true);
            if ($at === false) {
                $names[] = $m[1];
                $at = count($names) - 1;
            }

            return '{'.($at + 1).'}';
        }, $text);

        return [$placed, $names];
    }

    /** @param list<string> $names */
    public static function named(string $placed, array $names): string
    {
        return (string) preg_replace_callback('/\{(\d+)\}/', fn (array $m) => isset($names[(int) $m[1] - 1]) ? '{'.$names[(int) $m[1] - 1].'}' : $m[0], $placed);
    }

    /** The text as it is written now, its places still empty. */
    public static function plain(string $text): string
    {
        return self::find($text, app()->getLocale()) ?? $text;
    }

    /** The other way round: "{name} left" is kept as "{1} left". @param list<string> $names */
    public static function numbered(string $text, array $names): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $m) => ($at = array_search($m[1], $names, true)) === false ? $m[0] : '{'.($at + 1).'}', $text);
    }

    /**
     * What an admin wrote for it: in this language, else in English; null for the original.
     *
     * @param  array<string, mixed>  $vars
     */
    private static function find(string $text, string $language, array $vars = []): ?string
    {
        foreach (array_unique([$language, Language::ENGLISH]) as $code) {
            if (($written = self::written($code)) === []) {
                continue;
            }
            [$id, $names] = self::placed($text);
            $number = $vars === [] ? null : Numbers::in($names, $vars);
            $form = $number === null ? null : Numbers::form($code, $number);
            $own = ($form === null ? null : $written[Numbers::key($form, $id)] ?? null) ?? $written[$id] ?? null;
            if ($own !== null) {
                return self::named($own, $names);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $vars */
    private static function fill(string $text, array $vars): string
    {
        $vars += ['app' => config('app.name')];

        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text);
    }

    /** @return array<string, string> original => text */
    public static function written(string $language): array
    {
        return self::$loaded[$language] ??= Cache::rememberForever("words:$language", fn () => DB::table('wordings')->where('language', $language)->pluck('text', 'original')->all());
    }

    /**
     * Saves and publishes at once. An empty text, or the original, takes it away again.
     *
     * @param  array<string, string|null>  $texts  original => text
     * @return int how many are different now
     */
    public static function publish(string $language, array $texts, ?int $by): int
    {
        self::tidy();
        $before = self::written($language);
        $changed = 0;
        DB::transaction(function () use ($language, $texts, $by, $before, &$changed) {
            foreach ($texts as $original => $text) {
                $original = (string) $original;
                if (str_starts_with($original, '@') && ($id = self::originalOf($original)) !== '' && self::standsAlone(Catalogue::all()[$id])) {
                    $original = $id;
                }
                $text = trim(str_replace("\r\n", "\n", (string) $text));
                if ($text === '' || ($language === Language::ENGLISH && $text === self::originalOf($original))) {
                    $changed += isset($before[$original]) ? DB::table('wordings')->where(['language' => $language, 'original' => $original])->delete() : 0;
                } elseif (($before[$original] ?? null) !== $text) {
                    DB::table('wordings')->updateOrInsert(['language' => $language, 'original' => $original], ['text' => $text, 'updated_by' => $by, 'updated_at' => now(), 'created_at' => now()]);
                    $changed++;
                }
            }
            if ($changed > 0) {
                Language::query()->whereKey($language)->increment('version');
                // A language without a text of its own says the English one: that one may have changed.
                if ($language === Language::ENGLISH) {
                    Language::query()->where('code', '<>', $language)->increment('version');
                }
            }
        });
        self::forget();

        return $changed;
    }

    /**
     * Whether it is written wherever it stands: as a whole, or place by place.
     *
     * @param  array{web: list<string>, phone: list<string>, server: list<string>}  $at
     * @param  array<string, string>  $written
     */
    public static function isWritten(string $id, array $at, array $written): bool
    {
        return isset($written[$id]) || ($at['web'] !== [] && $at['phone'] === [] && $at['server'] === [] && array_filter($at['web'], fn (string $name) => ! isset($written['@'.$name])) === []);
    }

    /**
     * A text that stands in one place alone is kept as itself, never as that
     * place: what is written for the place would win on the website, and the
     * admin has one field for the two (the footer's texts could no longer be
     * changed, 2026-12-31). The one written last stays.
     */
    public static function tidy(): int
    {
        $moved = 0;
        foreach (DB::table('wordings')->where('original', 'like', '@%')->get() as $place) {
            $text = Catalogue::web()[substr($place->original, 1)] ?? null;
            $id = $text === null ? '' : self::id($text);
            if ($text === null || ! self::standsAlone(Catalogue::all()[$id])) {
                continue;
            }
            $whole = DB::table('wordings')->where(['language' => $place->language, 'original' => $id])->first();
            if ($whole !== null && $whole->updated_at >= $place->updated_at) {
                DB::table('wordings')->where('id', $place->id)->delete();
            } else {
                $whole === null ?: DB::table('wordings')->where('id', $whole->id)->delete();
                DB::table('wordings')->where('id', $place->id)->update(['original' => $id]);
            }
            $moved++;
        }
        if ($moved > 0) {
            Language::query()->increment('version');
            self::forget();
        }

        return $moved;
    }

    /** @param array{web: list<string>, phone: list<string>, server: list<string>} $at */
    public static function standsAlone(array $at): bool
    {
        return count($at['web']) + min(1, count($at['phone'])) + min(1, count($at['server'])) < 2;
    }

    private static function originalOf(string $original): string
    {
        // A form for a number has no original.
        if (Numbers::read($original) !== null) {
            return '';
        }

        return str_starts_with($original, '@') ? self::id(Catalogue::web()[substr($original, 1)] ?? '') : $original;
    }

    public static function forget(): void
    {
        foreach (DB::table('languages')->pluck('code') as $code) {
            Cache::forget("words:$code");
        }
        Cache::forget('languages');
        self::$loaded = [];
    }

    /** Which language the answer is in and how often that was published: "lv.3". */
    public static function stamp(): string
    {
        $language = Language::orEnglish(app()->getLocale());

        return $language.'.'.(Language::active()[$language]['version'] ?? 1);
    }

    /** For the page's head: the website reads it before it draws anything. */
    public static function tag(): string
    {
        $language = Language::orEnglish(app()->getLocale());
        $words = ['language' => $language, 'version' => Language::active()[$language]['version'] ?? 1, 'languages' => Language::choices(), 'plural' => Numbers::table($language), 'texts' => (object) self::forWeb($language)];

        return '<script type="application/json" id="words">'.json_encode($words, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).'</script>';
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

    /**
     * For the website: only what differs from what it was built with, by the names of its texts;
     * a form for some numbers as `name~one`.
     *
     * @return array<string, string>
     */
    public static function forWeb(string $language): array
    {
        $own = self::written($language);
        $english = $language === Language::ENGLISH ? $own : self::written(Language::ENGLISH);
        if ($own === [] && $english === []) {
            return [];
        }
        $texts = [];
        $forms = array_keys(Numbers::forms($language));
        foreach (Catalogue::web() as $name => $original) {
            [$id, $names] = self::placed($original);
            $text = $own['@'.$name] ?? $own[$id] ?? $english['@'.$name] ?? $english[$id] ?? null;
            if ($text !== null) {
                $texts[$name] = self::named($text, $names);
            }
            if (! isset($own['@'.$name])) {
                foreach ($forms as $form) {
                    if (isset($own[$key = Numbers::key($form, $id)])) {
                        $texts["$name~$form"] = self::named($own[$key], $names);
                    }
                }
            }
        }

        return $texts;
    }

    /**
     * For the iPhone app: by the English original; a form for some numbers as `~one~original`.
     *
     * @return array<string, string>
     */
    public static function forPhone(string $language): array
    {
        // The English forms are for English numbers.
        $all = $language === Language::ENGLISH ? self::written($language) : self::written($language) + array_filter(self::written(Language::ENGLISH), fn (int|string $key) => Numbers::read((string) $key) === null, ARRAY_FILTER_USE_KEY);

        $phone = Catalogue::phone();

        return array_filter($all, fn (int|string $key) => isset($phone[$key]) || (($form = Numbers::read((string) $key)) !== null && isset($phone[$form[1]])), ARRAY_FILTER_USE_KEY);
    }
}
