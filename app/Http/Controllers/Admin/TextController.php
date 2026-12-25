<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Site\SiteTexts;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The site's legal pages. */
class TextController extends Controller
{
    public function index(): View
    {
        return view('admin.texts.index', ['pages' => collect(SiteTexts::PAGES)->map(fn (string $title, string $key) => [
            'title' => $title, 'version' => SiteTexts::version($key), 'changed' => SiteTexts::query()->whereKey($key)->exists(),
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
}
