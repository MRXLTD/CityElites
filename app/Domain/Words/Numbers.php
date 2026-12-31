<?php

namespace App\Domain\Words;

/**
 * One and many, as each language has them (user decision 2026-12-31): Latvian
 * says "1 pieejams ielūgums" with 1, 21 and 31, "3 pieejami ielūgumi" with 3 and
 * something of its own with 0, 10 and 11. The rules are Unicode's (CLDR), read
 * from PHP's intl; the apps get them as one letter for each number from 0 to 199.
 *
 * A form is kept beside its text as `~one~{original}`, for one language.
 */
final class Numbers
{
    /** As the apps name them. */
    public const LETTERS = ['o' => 'one', 't' => 'two', 'f' => 'few', 'm' => 'many', 'z' => 'zero', 'x' => 'other'];

    /** What is filled in and can be a number, by its name in the code. */
    private const NAMES = ['count', 'n', 'max', 'min', 'months', 'hours', 'days', 'dates', 'minutes', 'seconds', 'held', 'capacity', 'places', 'used', 'limit', 'total', 'letters', 'digits', 'number',
        'conversations', 'more', 'guests', 'age', 'edit_window_minutes', 'linkMinutes', 'invite_days', 'max_locations', 'first_min'];

    /** Only in the iPhone app, where nothing has a name. */
    private const PHONE = ['{1} members', '{1} dates, {2}', '{1} have joined through you.', 'You plus up to {1}'];

    /** Words that stand below or beside a number of their own, by their names on the website. */
    private const BESIDE = ['home.statEligible', 'home.statRequests', 'home.statUpcoming', 'home.statCompleted', 'house.statToday', 'house.statUpcoming', 'house.statApprove', 'house.requestsTitle', 'editor.booked', 'editor.eligible'];

    /** @var array<string, string> */
    private static array $tables = [];

    /** @var array<string, true>|null */
    private static ?array $beside = null;

    /** One letter for each number from 0 to 199; from 200 on it goes by the last two digits. */
    public static function table(string $language): string
    {
        return self::$tables[$language] ??= (function () use ($language) {
            $say = new \MessageFormatter($language, '{0,plural,zero{z}one{o}two{t}few{f}many{m}other{x}}');

            return implode('', array_map(fn (int $n) => (string) $say->format([$n]), range(0, 199)));
        })();
    }

    /** The form for this number, for example "few"; null where the text itself is the one. */
    public static function form(string $language, int $number): ?string
    {
        $table = self::table($language);
        $letter = $table[$number < 200 ? $number : 100 + $number % 100];

        return $letter === self::main($table) ? null : self::LETTERS[$letter];
    }

    /**
     * The forms of a language beside the text itself, with some numbers they are for.
     *
     * @return array<string, list<int>> form => numbers, the first ones
     */
    public static function forms(string $language): array
    {
        $table = self::table($language);
        $forms = [];
        foreach (self::LETTERS as $letter => $name) {
            if ($letter !== self::main($table) && str_contains($table, $letter)) {
                $forms[$name] = array_slice(array_keys(str_split($table), $letter, true), 0, 4);
            }
        }

        return $forms;
    }

    /** Numbers the text itself is for. @return list<int> */
    public static function rest(string $language): array
    {
        $table = self::table($language);

        return array_slice(array_keys(str_split($table), self::main($table), true), 0, 4);
    }

    /** "Other" is only for fractions in some languages (Polish): their many are the rest then. */
    private static function main(string $table): string
    {
        return str_contains($table, 'x') ? 'x' : 'm';
    }

    /**
     * Whether a text changes with a number. In English, one has a text of its own
     * wherever the number is in the text.
     *
     * @param  array{names: list<string>}  $at
     */
    public static function counts(string $id, array $at, string $language): bool
    {
        return isset(self::beside()[$id]) || ($language !== Language::ENGLISH && (array_intersect($at['names'], self::NAMES) !== [] || in_array($id, self::PHONE, true)));
    }

    public static function isNumber(string $name): bool
    {
        return in_array($name, self::NAMES, true);
    }

    /** @return array<string, true> */
    public static function beside(): array
    {
        return self::$beside ??= array_fill_keys(array_map(fn (string $name) => Words::id(Catalogue::web()[$name] ?? $name), self::BESIDE), true);
    }

    public static function key(string $form, string $id): string
    {
        return "~$form~$id";
    }

    /** @return array{0: string, 1: string}|null the form and its text's original */
    public static function read(string $key): ?array
    {
        return preg_match('/^~(zero|one|two|few|many)~(.+)$/su', $key, $m) ? [$m[1], $m[2]] : null;
    }

    /**
     * The number that decides: the first whole one in the text's own order.
     *
     * @param  list<string>  $names
     * @param  array<string, mixed>  $vars
     */
    public static function in(array $names, array $vars): ?int
    {
        foreach ($names as $name) {
            if (is_scalar($vars[$name] ?? null) && preg_match('/^\d{1,9}$|^\d{1,3}(?:[ ,.\x{00A0}\x{202F}]\d{3}){1,2}$/u', (string) $vars[$name])) {
                return (int) preg_replace('/\D/', '', (string) $vars[$name]);
            }
        }

        return null;
    }
}
