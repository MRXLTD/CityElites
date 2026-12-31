<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Languages;
use App\Domain\Site\SiteTexts;
use App\Domain\Words\Catalogue;
use App\Domain\Words\Language;
use App\Domain\Words\Samples;
use App\Domain\Words\Words;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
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
            'groups' => array_map(fn (array $of) => array_map(fn (array $g) => ['title' => $g['title'], 'all' => count($g['ids']), 'written' => count(array_intersect_key($written, array_flip($g['ids'])))], $of), Catalogue::groups()),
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
        $show = in_array($request->query('show'), ['changed', 'missing'], true) ? (string) $request->query('show') : 'all';
        $of = $part === null ? null : (Catalogue::groups()[$part][$group] ?? abort(404));
        $written = Words::written($language->code);
        $all = Catalogue::all();

        $ids = array_values(array_filter($of['ids'] ?? array_map('strval', array_keys($all)), function (string $id) use ($all, $written, $q, $show) {
            $own = isset($written[$id]) || array_filter($all[$id]['web'], fn (string $name) => isset($written['@'.$name])) !== [];

            return match ($show) { 'changed' => $own, 'missing' => ! $own, default => true }
                && ($q === '' || mb_stripos(Words::named($id, $all[$id]['names']), $q) !== false || mb_stripos($written[$id] ?? '', $q) !== false);
        }));
        $at = max(1, (int) $request->query('page', 1));
        $texts = new LengthAwarePaginator(array_map(fn (string $id) => $this->entry($id, $all[$id], $written, $language->code), array_slice($ids, ($at - 1) * self::EACH, self::EACH)),
            count($ids), self::EACH, $at, ['path' => $request->url(), 'query' => $request->except('page')]);

        return view('admin.texts.page', [
            'language' => $language, 'languages' => $this->languages(), 'q' => $q, 'show' => $show, 'texts' => $texts,
            'part' => $part, 'group' => $group, 'title' => $of['title'] ?? 'All texts',
            'email' => $part === 'emails' ? collect(Samples::NAMES)->keys()->first(fn (string $name) => strtolower($name) === $group) : null,
            'path' => $part === 'site' ? (['how' => '/how-it-works', 'download' => '/download', 'about' => '/about', 'contact' => '/contact'][$group] ?? '/') : null,
        ]);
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
        $changed = Words::publish($data['language'], $new, $request->user()->id);

        return back()->with('admin_success', match (true) {
            $changed === 0 => 'Nothing was different.',
            $changed === 1 => 'Published 1 text. It is on the website and in the apps now.',
            default => "Published {$changed} texts. They are on the website and in the apps now.",
        });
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

        return response()->streamDownload(function () use ($written, $english) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Key', 'Where', 'English', 'Text'], escape: '');
            foreach (Catalogue::all() as $id => $at) {
                $id = (string) $id;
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

        return $this->languages()->mapWithKeys(fn (Language $l) => [$l->code => $l->code === Language::ENGLISH ? 100 : (int) floor(100 * count(array_intersect_key(Words::written($l->code), $all)) / count($all))])->all();
    }

    /**
     * @param  array{names: list<string>, web: list<string>, phone: list<string>, server: list<string>}  $at
     * @param  array<string, string>  $written
     * @return array{field: string, english: string, text: string, original: string|null, where: string, places: list<array{field: string, name: string, text: string}>}
     */
    private function entry(string $id, array $at, array $written, string $language): array
    {
        $english = Words::named($language === Language::ENGLISH ? $id : (Words::written(Language::ENGLISH)[$id] ?? $id), $at['names']);

        return [
            'field' => self::field($id), 'english' => $english,
            'text' => isset($written[$id]) ? Words::named($written[$id], $at['names']) : ($language === Language::ENGLISH ? $english : ''),
            'original' => $language === Language::ENGLISH && isset($written[$id]) ? $english : null,
            'where' => $this->where($at),
            // One place of the website can say something of its own.
            'places' => count($at['web']) + min(1, count($at['phone'])) + min(1, count($at['server'])) < 2 ? [] : array_map(fn (string $name) => [
                'field' => self::field('@'.$name), 'name' => $name, 'text' => Words::named($written['@'.$name] ?? '', Words::placed(Catalogue::web()[$name])[1]),
            ], $at['web']),
        ];
    }

    /** @param array{web: list<string>, phone: list<string>, server: list<string>, names: list<string>} $at */
    private function where(array $at): string
    {
        $web = array_unique(array_map(fn (string $name) => Catalogue::title($name), $at['web']));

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
        }
        foreach (Catalogue::web() as $name => $text) {
            [$id, $names] = Words::placed($text);
            $fields[self::field('@'.$name)] = ['@'.$name, $id, $names];
        }

        return $fields;
    }
}
