<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Changelog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What changed with every version. Read only: it is the file CHANGELOG.md. */
class ChangelogController extends Controller
{
    public function index(Request $request): View
    {
        $kind = $request->string('kind')->toString();
        $kind = isset(Changelog::KINDS[$kind]) ? $kind : '';
        $search = trim($request->string('q')->toString());

        $found = Changelog::only(Changelog::versions(), '', $search);
        $totals = array_map(fn (string $k) => array_sum(array_map(fn (array $v) => count($v['kinds'][$k] ?? []), $found)), array_combine(array_keys(Changelog::KINDS), array_keys(Changelog::KINDS)));

        return view('admin.changelog.index', ['versions' => Changelog::only($found, $kind, $search), 'totals' => $totals, 'kind' => $kind, 'search' => $search]);
    }
}
