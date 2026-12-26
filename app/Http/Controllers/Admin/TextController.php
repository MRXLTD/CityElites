<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Site\SiteTexts;
use App\Domain\Site\SiteWords;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What the website says: its pages text by text, and the legal pages as a whole. */
class TextController extends Controller
{
    public function index(): View
    {
        return view('admin.texts.index', ['pages' => collect(SiteTexts::PAGES)->map(fn (string $title, string $key) => [
            'title' => $title, 'version' => SiteTexts::version($key), 'changed' => SiteTexts::query()->whereKey($key)->exists(),
        ])->all(), 'website' => collect(SiteWords::PAGES)->map(fn (array $page, string $key) => [
            'title' => $page[0], 'changed' => count(array_intersect_key(SiteWords::changed(), SiteWords::of($key))),
        ])->all()]);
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

    public function page(string $page): View
    {
        abort_unless(isset(SiteWords::PAGES[$page]), 404);

        return view('admin.texts.page', ['page' => $page, 'title' => SiteWords::PAGES[$page][0], 'texts' => SiteWords::of($page), 'changed' => SiteWords::changed(),
            'path' => ['how' => '/how-it-works', 'download' => '/download', 'about' => '/about', 'contact' => '/contact'][$page] ?? '/']);
    }

    public function updatePage(Request $request, string $page): RedirectResponse
    {
        abort_unless(isset(SiteWords::PAGES[$page]), 404);
        // Names have dots, so the fields are numbered in the page's order.
        $names = array_keys(SiteWords::of($page));
        $data = $request->validate(['texts' => ['required', 'array', 'size:'.count($names)], 'texts.*' => ['nullable', 'string', 'max:1000']]);
        $texts = array_combine($names, array_values($data['texts']));
        $problems = [];
        foreach (array_values(SiteWords::of($page)) as $i => $original) {
            if (trim((string) $data['texts'][$i]) !== '' && ($problem = SiteWords::problem($original, (string) $data['texts'][$i])) !== null) {
                $problems["texts.{$i}"] = $problem;
            }
        }
        if ($problems !== []) {
            return back()->withInput()->withErrors($problems);
        }
        SiteWords::save($page, $texts, $request->user()->id);

        return back()->with('admin_success', 'Saved. The website says it now.');
    }
}
