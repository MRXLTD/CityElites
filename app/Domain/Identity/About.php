<?php

namespace App\Domain\Identity;

use App\Models\ProfileAbout;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * A line under the name and an About page (user decisions 2026-12-26; nobody had
 * a bio before): up to three of ten questions, facts that are good to know, links
 * and a few words of their own. All of it is optional, and what is empty is never
 * shown. The words are here alone: the apps show what the server says.
 */
final class About
{
    public const INTRO = 100;

    public const ANSWERS = 3;

    public const ANSWER = 150;

    public const DETAIL = 120;

    public const LINKS = 5;

    public const MORE = 300;

    /** Asked in this order; a key is never used for another question. */
    private const QUESTIONS = [
        'influencer' => [
            'make_best' => 'What I make best',
            'ideal_evening' => 'My ideal evening',
            'ask_me' => 'Ask me about',
            'style' => 'My style in three words',
            'follow_for' => 'People follow me for',
            'back_to' => 'A place I keep going back to',
            'best_served' => 'The best thing I’ve ever been served',
            'wish_list' => 'On my wish list',
            'always_bring' => 'I always bring',
            'get_on' => 'You’ll get on with me if',
        ],
        'brand' => [
            'known_for' => 'What we’re known for',
            'try_first' => 'Try this first',
            'loved_for' => 'Creators love us for',
            'three_words' => 'Our place in three words',
            'began' => 'How it all began',
            'best_seat' => 'The best seat in the house',
            'secret' => 'Our best-kept secret',
            'come_by' => 'Come by when',
            'care_about' => 'What we care about',
            'perfect_visit' => 'A perfect visit looks like',
        ],
    ];

    /** key => [name, an example]. Opening hours, links and a creator's languages have fields of their own. */
    private const DETAILS = [
        'influencer' => [
            'formats' => ['What I make', 'Reels, photos, live sets'],
            'equipment' => ['My equipment', 'Camera, drone, two lights'],
            'days' => ['Best days', 'Thursday to Sunday'],
            'ready' => ['Ready within', '3 days after the visit'],
            'company' => ['I usually bring', 'One friend who helps me film'],
        ],
        'brand' => [
            'filming' => ['Filming', 'Tripods welcome, no flash'],
            'dress' => ['Dress code', 'Smart casual'],
            // Chosen from the list, for service and team alike (user decision 2026-12-30); kept in words.
            'languages' => ['Languages', 'English, Portuguese'],
            'way' => ['Getting here', '5 minutes from the station'],
            'parking' => ['Parking', 'Free after 18:00, in our street'],
            'good_for' => ['Good for', 'Couples and small groups'],
            'prices' => ['Prices', 'Mains from €18'],
            'family' => ['Dogs and children', 'Both welcome'],
        ],
    ];

    private const DAYS = [1 => ['Mon', 'Monday'], ['Tue', 'Tuesday'], ['Wed', 'Wednesday'], ['Thu', 'Thursday'], ['Fri', 'Friday'], ['Sat', 'Saturday'], ['Sun', 'Sunday']];

    /** @return array<string, string> */
    public static function questions(User $user): array
    {
        return array_map(w(...), self::QUESTIONS[$user->account_type] ?? []);
    }

    /** @return array<string, array{string, string}> */
    public static function details(User $user): array
    {
        return array_map(fn (array $d) => array_map(w(...), $d), self::DETAILS[$user->account_type] ?? []);
    }

    public static function of(User $user): ProfileAbout
    {
        return ProfileAbout::query()->find($user->id) ?? new ProfileAbout(['user_id' => $user->id]);
    }

    /**
     * Only the parts given are replaced; nothing left takes the whole of it away.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(User $user, array $data): void
    {
        $text = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;
        $set = [];
        foreach (['intro', 'more'] as $field) {
            if (array_key_exists($field, $data)) {
                // One line stays one line.
                $set[$field] = $text($field === 'intro' ? preg_replace('/\s+/u', ' ', (string) $data[$field]) : $data[$field]);
            }
        }
        if (array_key_exists('answers', $data)) {
            $set['answers'] = array_values(array_filter(array_map(fn (array $a) => ['key' => $a['key'], 'answer' => $text($a['answer'] ?? '')], $data['answers'] ?? []), fn (array $a) => $a['answer'] !== null)) ?: null;
        }
        if (array_key_exists('details', $data)) {
            $given = collect($data['details'] ?? [])->mapWithKeys(fn (array $d) => [$d['key'] => $text($d['value'] ?? '')])->filter();
            // Always in the order of the list.
            $set['details'] = collect(self::details($user))->intersectByKeys($given)->map(fn ($x, string $key) => $given[$key])->all() ?: null;
        }
        if (array_key_exists('languages', $data)) {
            $given = $set['details'] ?? (array_key_exists('details', $set) ? [] : self::of($user)->details ?? []);
            $given['languages'] = Languages::written($data['languages'] ?? []);
            $given = array_filter($given, fn ($v) => $v !== null);
            $set['details'] = collect(self::details($user))->intersectByKeys($given)->map(fn ($x, string $key) => $given[$key])->all() ?: null;
        }
        if (array_key_exists('hours', $data)) {
            $set['hours'] = OpeningHours::from($data['hours']);
        }
        if (array_key_exists('links', $data)) {
            $set['links'] = array_values(array_map(fn (array $l) => ['name' => $text($l['name'] ?? ''), 'url' => $l['url']], $data['links'] ?? [])) ?: null;
        }

        $about = self::of($user);
        $about->fill($set);
        $empty = collect(['intro', 'answers', 'details', 'hours', 'links', 'more'])->every(fn (string $f) => blank($about->{$f}));
        $empty ? ($about->exists ? $about->delete() : null) : $about->save();
    }

    public static function clear(User $user): void
    {
        ProfileAbout::query()->whereKey($user->id)->delete();
    }

    /** With https:// in front where somebody leaves it out; null for anything that isn't a web address. */
    public static function url(?string $typed): ?string
    {
        $url = trim((string) $typed);
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = 'https://'.$url;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ! isset($parts['user']) && preg_match('/^([\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+\p{L}[\p{L}\p{N}-]+$/u', $host) ? $url : null;
    }

    /**
     * What a profile shows; null when there is nothing (the tab is not there then).
     *
     * @return array{answers: list<array{key: string, question: string, answer: string}>, details: list<array{key: string, label: string, value: string}>, hours: list<array{days: string, time: string}>, links: list<array{name: string, url: string}>, more: string|null}|null
     */
    public static function shown(User $user, ProfileAbout $about): ?array
    {
        $shown = [
            'answers' => self::answers($user, $about),
            'details' => [...self::languages($user), ...self::facts($user, $about)],
            'hours' => self::hours($about->hours ?? []),
            'links' => array_map(fn (array $l) => ['name' => $l['name'] ?? Str::limit(rtrim((string) preg_replace('#^https?://(www\.)?#i', '', $l['url']), '/'), 60), 'url' => $l['url']], $about->links ?? []),
            'more' => $about->more,
        ];

        return array_filter($shown) === [] ? null : $shown;
    }

    /** @return list<array{key: string, question: string, answer: string}> */
    public static function answers(User $user, ProfileAbout $about): array
    {
        $questions = self::questions($user);
        $answers = [];
        foreach ($about->answers ?? [] as $a) {
            if (isset($questions[$a['key']])) {
                $answers[] = ['key' => (string) $a['key'], 'question' => (string) $questions[$a['key']], 'answer' => (string) $a['answer']];
            }
        }

        return $answers;
    }

    /** @return list<array{key: string, label: string, value: string}> */
    public static function facts(User $user, ProfileAbout $about): array
    {
        $given = $about->details ?? [];
        $facts = [];
        foreach (self::details($user) as $key => [$label]) {
            if (isset($given[$key])) {
                $facts[] = ['key' => $key, 'label' => $label, 'value' => $key === 'languages' ? (Languages::named(Languages::read((string) $given[$key])) ?? (string) $given[$key]) : (string) $given[$key]];
            }
        }

        return $facts;
    }

    /** A creator's, chosen from a list in Your profile. @return list<array{key: string, label: string, value: string}> */
    private static function languages(User $user): array
    {
        $words = Languages::words($user->influencerProfile);

        return $words === null ? [] : [['key' => 'languages', 'label' => w('Languages'), 'value' => $words]];
    }

    /** Whether they have written anything themselves (their languages alone don't fill a page). */
    public static function isWritten(ProfileAbout $about): bool
    {
        return collect(['answers', 'details', 'hours', 'links', 'more'])->contains(fn (string $f) => filled($about->{$f}));
    }

    /** @return list<array{day: int, opens: string|null, closes: string|null}>|null */
    public static function week(ProfileAbout $about): ?array
    {
        return $about->hours;
    }

    /** @return list<array{name: string|null, url: string}> */
    public static function links(ProfileAbout $about): array
    {
        return $about->links ?? [];
    }

    /**
     * Days in a row with the same hours stand together: "Tue to Thu".
     *
     * @param  list<array{day: int, opens: string|null, closes: string|null}>  $week
     * @return list<array{days: string, time: string}>
     */
    public static function hours(array $week): array
    {
        $rows = [];
        foreach ($week as $h) {
            $time = $h['opens'] === null ? w('Closed') : $h['opens'].' – '.$h['closes'];
            $last = array_key_last($rows);
            if ($last !== null && $rows[$last]['time'] === $time && $rows[$last]['to'] === $h['day'] - 1) {
                $rows[$last]['to'] = $h['day'];
            } else {
                $rows[] = ['from' => $h['day'], 'to' => $h['day'], 'time' => $time];
            }
        }

        return array_map(fn (array $r) => [
            'days' => match ($r['to'] - $r['from']) {
                0 => w(self::DAYS[$r['from']][1]),
                1 => w('{from} and {to}', ['from' => w(self::DAYS[$r['from']][0]), 'to' => w(self::DAYS[$r['to']][0])]),
                6 => w('Every day'),
                default => w('{from} to {to}', ['from' => w(self::DAYS[$r['from']][0]), 'to' => w(self::DAYS[$r['to']][0])]),
            },
            'time' => $r['time'],
        ], $rows);
    }
}
