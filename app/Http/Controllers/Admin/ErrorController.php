<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ops\ErrorReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Errors of the server, the website and the iPhone app, by kind (ErrorLog collects them). */
class ErrorController extends Controller
{
    public function index(Request $request): View
    {
        $settled = $request->query('show') === 'settled';
        $source = array_key_exists((string) $request->query('source'), ErrorReport::SOURCES) ? (string) $request->query('source') : '';

        return view('admin.errors.index', [
            'reports' => ErrorReport::query()->when($settled, fn ($q) => $q->whereNotNull('resolved_at'), fn ($q) => $q->whereNull('resolved_at'))
                ->when($source !== '', fn ($q) => $q->where('source', $source))
                ->orderByDesc('last_seen_at')->paginate(50)->withQueryString(),
            'open' => ErrorReport::query()->whereNull('resolved_at')->count(),
            'settled' => $settled,
            'source' => $source,
        ]);
    }

    public function show(ErrorReport $report): View
    {
        return view('admin.errors.show', ['report' => $report]);
    }

    /** Settled: out of the list. When it happens again it is back, with an email. */
    public function resolve(ErrorReport $report): RedirectResponse
    {
        $report->forceFill(['resolved_at' => now()])->save();

        return redirect()->route('admin.errors.index')->with('admin_success', 'Settled. If it happens again, it comes back.');
    }

    public function destroy(ErrorReport $report): RedirectResponse
    {
        $report->delete();

        return redirect()->route('admin.errors.index')->with('admin_success', 'The error is deleted.');
    }
}
