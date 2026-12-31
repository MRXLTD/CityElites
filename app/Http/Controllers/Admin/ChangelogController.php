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

        return view('admin.changelog.index', ['versions' => Changelog::only(Changelog::versions(), $kind, $search), 'kind' => $kind, 'search' => $search]);
    }
}
