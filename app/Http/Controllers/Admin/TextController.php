<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Languages;
use App\Domain\Site\SiteTexts;
use App\Domain\Words\Catalogue;
use App\Domain\Words\GoogleTranslate;
use App\Domain\Words\Language;
use App\Domain\Words\Numbers;
use App\Domain\Words\Places;
use App\Domain\Words\Samples;
use App\Domain\Words\TranslateException;
use App\Domain\Words\Words;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every text of the website, the web app, the iPhone app, the emails and the
 * notices, in every language (user decision 2026-12-30), and the legal pages
 * as a whole. What is published counts at once, without an app update.
 */
class TextController extends Controller
{
    private const EACH = 60;

    private const PARTS = ['site' => 'Website', 'app' => 'App', 'emails' => 'Emails', 'notices' => 'Notices and answers'];

    /** Written from right to left: the apps are not laid out for that. */
    private const NOT_YET = ['ar', 'he', 'fa', 'ur'];

    public function index(Request $request): View
    {
        $language = $this->language($request);
        $written = Words::written($language->code);

        return view('admin.texts.index', [
            'language' => $language, 'languages' => $this->languages(), 'parts' => self::PARTS,
            'groups' => array_map(fn (array $of) => array_map(fn (array $g) => ['title' => $g['title'], 'all' => count($g['ids']), 'written' => count(array_filter($g['ids'], fn (string $id) => Words::isWritten($id, Catalogue::all()[$id], $written)))], $of), Catalogue::groups()),
            'done' => $this->done(),
            'offered' => array_diff_key(Languages::NAMES, array_flip(self::NOT_YET), $this->languages()->keyBy('code')->all()),
            'pages' => collect(SiteTexts::PAGES)->map(fn (string $title, string $key) => [
                'title' => $title, 'version' => SiteTexts::version($key), 'changed' => SiteTexts::query()->whereKey($key)->exists(),
            ])->all(),
        ]);
    }

    /** One group of texts, or what the search finds in all of them. */
    public function page(Request $request, ?string $part = null, ?string $group = null): View
    {
        $language = $this->language($request);
        $q = trim((string) $request->query('q', ''));
        $show = in_array($request->query('show'), ['changed', 'missing', 'numbers'], true) ? (string) $request->query('show') : 'all';
        $of = $part === null ? null : (Catalogue::groups()[$part][$group] ?? abort(404));
        $written = Words::written($language->code);
        $all = Catalogue::all();

        // What was saved a moment ago stays in view, though it is no longer "Not written yet".
        $just = array_flip((array) $request->session()->get('texts_saved', []));
        $ids = array_values(array_filter($of['ids'] ?? array_map('strval', array_keys($all)), function (string $id) use ($all, $written, $q, $show, $just, $language) {
            $places = array_intersect_key($written, array_flip(array_map(fn (string $name) => '@'.$name, $all[$id]['web'])));
            $forms = $this->formsOf($id, $all[$id], $language->code);
            $said = array_intersect_key($written, $forms);

            return match ($show) { 'changed' => isset($written[$id]) || $places !== [] || $said !== [], 'numbers' => $forms !== [] && (isset($just[$id]) || count($said) < count($forms)), 'missing' => isset($just[$id]) || ! Words::isWritten($id, $all[$id], $written), default => true }
                && ($q === '' || array_filter([Words::named($id, $all[$id]['names']), $written[$id] ?? '', ...array_values($places), ...array_values($said)], fn (string $text) => mb_stripos($text, $q) !== false) !== []);
        }));
        $at = max(1, (int) $request->query('page', 1));
        $texts = new LengthAwarePaginator(array_map(fn (string $id) => $this->entry($id, $all[$id], $written, $language->code) + $this->seen($id, $all[$id], "$part.$group", $language->code), array_slice($ids, ($at - 1) * self::EACH, self::EACH)),
            count($ids), self::EACH, $at, ['path' => $request->url(), 'query' => $request->except('page')]);

        return view('admin.texts.page', [
            'language' => $language, 'languages' => $this->languages(), 'q' => $q, 'show' => $show, 'texts' => $texts,
            'part' => $part, 'group' => $group, 'title' => $of['title'] ?? 'All texts',
            'forms' => Numbers::forms($language->code), 'google' => GoogleTranslate::isOn(),
            'email' => $part === 'emails' ? collect(Samples::NAMES)->keys()->first(fn (string $name) => strtolower($name) === $group) : null,
            'path' => $part === 'site' ? (['how' => '/how-it-works', 'download' => '/download', 'about' => '/about', 'contact' => '/contact'][$group] ?? '/') : null,
        ]);
    }

    /**
     * Where a text appears, for the sidebar: pictures of the app and the
     * website, or the email it stands in (user decision 2026-12-31).
     *
     * @param  array{server: list<string>}  $at
     * @return array{seen: array{pictures: array<string, list<array<string, mixed>>>, email: array{name: string, url: string}|null}}
     */
    private function seen(string $id, array $at, string $group, string $language): array
    {
        $email = null;
        foreach ($at['server'] as $file) {
            [$part, $key] = Catalogue::placeOf($file);
            if ($part === 'emails') {
                // What every email has is shown on the first of them.
                $name = collect(array_keys(Samples::NAMES))->first(fn (string $n) => strtolower($n) === $key) ?? array_key_first(Samples::NAMES);
                $email = ['name' => Samples::NAMES[$name][0], 'url' => route('admin.texts.email', [$name, 'language' => $language])];
                break;
            }
        }
        $pictures = array_map(fn (array $of) => array_map(fn (array $p) => ['url' => route('admin.texts.picture', [$p['view'], $p['picture']])] + $p, $of), Places::of($id, $email === null ? $group : ''));

        return ['seen' => ['pictures' => $pictures, 'email' => $email]];
    }

    public function picture(string $view, string $name): BinaryFileResponse
    {
        abort_unless(isset(Places::VIEWS[$view]) && is_file($file = Places::folder($view)."/$name.webp"), 404);

        return response()->file($file, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Save and publish. */
    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate(['language' => ['required', Rule::exists('languages', 'code')], 'texts' => ['required', 'array', 'max:900'], 'texts.*' => ['nullable', 'string', 'max:4000']]);
        $known = $this->fields();
        $new = [];
        $problems = [];
        foreach ($data['texts'] as $field => $text) {
            [$key, $id, $names] = $known[$field] ?? [null, '', []];
            if ($key === null) {
                continue;
            }
            $text = trim(str_replace("\r\n", "\n", (string) $text));
            if ($text !== '' && ($problem = Words::problem(Words::named($id, $names), $text)) !== null) {
                $problems["texts.$field"] = $problem;
            }
            $new[$key] = Words::numbered($text, $names);
        }
        if ($problems !== []) {
            return back()->withInput()->withErrors($problems);
        }
        $before = Words::written($data['language']);
        $changed = Words::publish($data['language'], $new, $request->user()->id);
        $saved = array_filter($new, fn (string $text, string $key) => $text !== '' && ($before[$key] ?? null) !== $text, ARRAY_FILTER_USE_BOTH);

        return back()->with('texts_saved', array_values(array_unique(array_map(fn (string $key) => str_starts_with($key, '@') ? Words::id(Catalogue::web()[substr($key, 1)]) : (Numbers::read($key)[1] ?? $key), array_map('strval', array_keys($saved))))))->with('admin_success', match (true) {
            $changed === 0 => 'Nothing was different.',
            $changed === 1 => 'Published 1 text. It is on the website and in the apps now.',
            default => "Published {$changed} texts. They are on the website and in the apps now.",
        });
    }

    /** One text as Google would say it: it goes into the field, and nothing is saved. */
    public function translate(Request $request): JsonResponse
    {
        $data = $request->validate(['language' => ['required', Rule::exists('languages', 'code'), Rule::notIn([Language::ENGLISH])], 'field' => ['required', 'string', 'max:20']]);
        [$key, $id, $names] = $this->fields()[$data['field']] ?? abort(404);
        $written = Words::written(Language::ENGLISH);
        // What our English says now, in this place if it has words of its own.
        $english = Words::named(($key !== $id ? $written[$key] ?? null : null) ?? $written[$id] ?? $id, $names);
        $form = Numbers::read($key);
        $numbers = $form === null ? [] : Numbers::forms($data['language'])[$form[0]] ?? [];
        // 1 is said with a word in some languages, and 0 with none: a larger one shows the form better.
        $number = $numbers === [] ? null : (collect($numbers)->first(fn (int $n) => $n > 1) ?? $numbers[0]);
        $counted = $number === null ? null : collect($names)->first(fn (string $n) => Numbers::isNumber($n)) ?? ($names[0] ?? null);
        if ($form === null && isset(Numbers::beside()[$id])) {
            $number = Numbers::rest($data['language'])[0] ?: 2;
        } elseif ($form === null && ($counted = collect($names)->first(fn (string $n) => Numbers::isNumber($n))) !== null) {
            $number = collect(Numbers::rest($data['language']))->first(fn (int $n) => $n > 1);
        }
        try {
            $said = GoogleTranslate::text($english, $data['language'], $number, $counted);
            if ($number !== null && Words::problem($english, $said) !== null) {
                $said = GoogleTranslate::text($english, $data['language']);
            }
        } catch (TranslateException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $said, 'problem' => Words::problem($english, $said)]);
    }

    public function addLanguage(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', Rule::in(array_keys(Languages::NAMES)), Rule::notIn(self::NOT_YET), Rule::unique('languages', 'code')]]);
        // As its readers call it: "latviešu", with a capital.
        $own = (string) \Locale::getDisplayLanguage($data['code'], $data['code']);
        Language::query()->create(['code' => $data['code'], 'name' => $own === '' || $own === $data['code'] ? Languages::NAMES[$data['code']] : mb_strtoupper(mb_substr($own, 0, 1)).mb_substr($own, 1), 'is_active' => false]);

        return redirect()->route('admin.texts.index', ['language' => $data['code']])->with('admin_success', Languages::NAMES[$data['code']].' is there. Nobody sees it until you switch it on.');
    }

    public function updateLanguage(Request $request, string $code): RedirectResponse
    {
        $language = Language::query()->findOrFail($code);
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'is_active' => ['nullable', 'boolean']]);
        $language->fill(['name' => trim($data['name']), 'is_active' => $code === Language::ENGLISH || $request->boolean('is_active')]);
        $language->version++;
        $language->save();

        return back()->with('admin_success', $language->is_active ? "Members can read {$language->name}." : "{$language->name} is switched off. Whoever had chosen it reads English.");
    }

    public function removeLanguage(string $code): RedirectResponse
    {
        abort_if($code === Language::ENGLISH, 422, 'English stays.');
        $language = Language::query()->findOrFail($code);
        $language->delete();

        return redirect()->route('admin.texts.index')->with('admin_success', "{$language->name} is removed, with its texts. Whoever had chosen it reads English.");
    }

    /** For a translator: every text with the English beside it, as a spreadsheet. */
    public function export(string $code): StreamedResponse
    {
        $language = Language::query()->findOrFail($code);
        $written = Words::written($code);
        $english = Words::written(Language::ENGLISH);

        return response()->streamDownload(function () use ($written, $english, $code) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Key', 'Where', 'English', 'Text'], escape: '');
            foreach (Catalogue::all() as $id => $at) {
                $id = (string) $id;
                foreach ($this->formsOf($id, $at, $code) as $key => $numbers) {
                    fputcsv($out, [self::field($key), $this->where($at).' · with '.implode(', ', $numbers).(count($numbers) > 3 ? '…' : ''), Words::named($english[$id] ?? $id, $at['names']), Words::named($written[$key] ?? '', $at['names'])], escape: '');
                }
                fputcsv($out, [self::field($id), $this->where($at), Words::named($english[$id] ?? $id, $at['names']), Words::named($written[$id] ?? '', $at['names'])], escape: '');
            }
            fclose($out);
        }, "texts-{$code}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The spreadsheet comes back: what is in its last column is published. */
    public function import(Request $request, string $code): RedirectResponse
    {
        Language::query()->findOrFail($code);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt']]);
        $rows = fopen($request->file('file')->getRealPath(), 'r');
        // Excel writes semicolons in some countries.
        $first = (string) fgets($rows);
        $by = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $head = array_map(fn (?string $h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\"\u{FEFF}")), str_getcsv($first, $by, escape: ''));
        $key = array_search('key', $head, true);
        $text = array_search('text', $head, true);
        if ($key === false || $text === false) {
            return back()->withErrors(['file' => 'The file needs the columns Key and Text, as in the export.']);
        }
        $known = $this->fields();
        $new = [];
        $wrong = [];
        while (($row = fgetcsv($rows, null, $by, escape: '')) !== false) {
            [$is, $id, $names] = $known[trim((string) ($row[$key] ?? ''))] ?? [null, '', []];
            $said = trim((string) ($row[$text] ?? ''));
            // An empty cell changes nothing: what is written stays.
            if ($is === null || $said === '') {
                continue;
            }
            if (Words::problem(Words::named($id, $names), $said) !== null || mb_strlen($said) > 4000) {
                $wrong[] = $said;
            } else {
                $new[$is] = Words::numbered($said, $names);
            }
        }
        fclose($rows);
        $changed = Words::publish($code, $new, $request->user()->id);
        $done = $changed === 1 ? 'Published 1 text.' : "Published {$changed} texts.";

        return back()->with('admin_success', $wrong === [] ? $done : $done.' Left out '.count($wrong).' whose words in braces are not those of the English text, the first: “'.mb_strimwidth($wrong[0], 0, 90, '…').'”.');
    }

    /** An email with made-up people, as it looks in this language now. */
    public function email(Request $request, string $name): Response
    {
        abort_unless(isset(Samples::NAMES[$name]), 404);

        return response(Samples::look($name, $this->language($request)->code)['html']);
    }

    public function sendEmail(Request $request, string $name): RedirectResponse
    {
        abort_unless(isset(Samples::NAMES[$name]), 404);
        $language = $this->language($request)->code;
        $now = app()->getLocale();
        app()->setLocale($language);
        $mail = Samples::all()[$name];
        app()->setLocale($now);
        Mail::to($request->user()->email)->locale($language)->send($mail);

        return back()->with('admin_success', "A sample is on its way to {$request->user()->email}.");
    }

    public function edit(string $page): View
    {
        abort_unless(isset(SiteTexts::PAGES[$page]), 404);

        return view('admin.texts.edit', ['page' => $page, 'title' => SiteTexts::PAGES[$page], 'body' => SiteTexts::source($page), 'changed' => SiteTexts::query()->whereKey($page)->exists()]);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        abort_unless(isset(SiteTexts::PAGES[$page]), 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:200000'], 'original' => ['nullable', 'boolean']]);
        SiteTexts::write($page, $request->boolean('original') ? null : ($data['body'] ?? null), $request->user()->id);

        return back()->with('admin_success', $request->boolean('original') ? 'Back to the text that came with the app.' : 'Saved. It is on the site and in the app now.');
    }

    private function language(Request $request): Language
    {
        return Language::query()->find((string) $request->input('language', Language::ENGLISH)) ?? Language::query()->findOrFail(Language::ENGLISH);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Language> */
    private function languages()
    {
        return Language::query()->orderByRaw("code <> 'en'")->orderBy('name')->get();
    }

    /** @return array<string, int> how much of each language is written, in percent */
    private function done(): array
    {
        $all = Catalogue::all();

        return $this->languages()->mapWithKeys(fn (Language $l) => [$l->code => $l->code === Language::ENGLISH ? 100 : (int) floor(100 * $this->count($l->code) / count($all))])->all();
    }

    private function count(string $language): int
    {
        $written = Words::written($language);

        return count(array_filter(Catalogue::all(), fn (array $at, int|string $id) => Words::isWritten((string) $id, $at, $written), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  array{names: list<string>, web: list<string>, phone: list<string>, server: list<string>}  $at
     * @param  array<string, string>  $written
     * @return array{field: string, english: string, text: string, original: string|null, where: string, places: list<array{field: string, name: string, text: string}>}
     */
    private function entry(string $id, array $at, array $written, string $language): array
    {
        // Written for its only place, before that became the text itself.
        $own = $written[$id] ?? (Words::standsAlone($at) && $at['web'] !== [] ? $written['@'.$at['web'][0]] ?? null : null);
        $english = Words::named($language === Language::ENGLISH ? $id : (Words::written(Language::ENGLISH)[$id] ?? $id), $at['names']);

        return [
            'field' => self::field($id), 'english' => $english,
            'text' => $own !== null ? Words::named($own, $at['names']) : ($language === Language::ENGLISH ? $english : ''),
            'original' => $language === Language::ENGLISH && $own !== null ? $english : null,
            'where' => $this->where($at),
            'google' => GoogleTranslate::isOn() || $language === Language::ENGLISH ? null : GoogleTranslate::page($english, $language),
            // "21 pieejams", "3 pieejami": a field for each form of this language.
            'forms' => array_map(fn (string $key, array $numbers) => [
                'field' => self::field($key), 'numbers' => implode(', ', $numbers).(count($numbers) > 3 ? '…' : ''), 'text' => Words::named($written[$key] ?? '', $at['names']),
            ], array_keys($forms = $this->formsOf($id, $at, $language)), array_values($forms)),
            // One place of the website can say something of its own.
            'places' => Words::standsAlone($at) ? [] : array_map(fn (string $name) => [
                'field' => self::field('@'.$name), 'name' => $name, 'text' => Words::named($written['@'.$name] ?? '', Words::placed(Catalogue::web()[$name])[1]),
            ], $at['web']),
        ];
    }

    /** @param array{names: list<string>} $at @return array<string, list<int>> what is kept => some numbers it is for */
    private function formsOf(string $id, array $at, string $language): array
    {
        $forms = [];
        foreach (Numbers::counts($id, $at, $language) ? Numbers::forms($language) : [] as $form => $numbers) {
            $forms[Numbers::key($form, $id)] = $numbers;
        }

        return $forms;
    }

    /** @param array{web: list<string>, phone: list<string>, server: list<string>, names: list<string>} $at */
    private function where(array $at): string
    {
        $web = array_unique(array_map(fn (string $name) => Catalogue::place($name), $at['web']));

        return implode(' · ', array_filter([
            count($web) > 3 ? count($at['web']).' places on the website' : implode(', ', $web),
            $at['phone'] === [] ? null : 'iPhone app',
            $at['server'] === [] ? null : implode(', ', array_unique(array_map(fn (string $file) => Catalogue::placeOf($file)[2], $at['server']))),
        ]));
    }

    private static function field(string $key): string
    {
        return substr(sha1($key), 0, 14);
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>}> the form's field => what is kept, its original and the names in it */
    private function fields(): array
    {
        $fields = [];
        foreach (Catalogue::all() as $id => $at) {
            $id = (string) $id;
            $fields[self::field($id)] = [$id, $id, $at['names']];
            foreach (Numbers::LETTERS as $form) {
                $fields[self::field($key = Numbers::key($form, $id))] = [$key, $id, $at['names']];
            }
        }
        foreach (Catalogue::web() as $name => $text) {
            [$id, $names] = Words::placed($text);
            $fields[self::field('@'.$name)] = ['@'.$name, $id, $names];
        }

        return $fields;
    }
}
