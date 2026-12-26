<?php

namespace App\Http\Controllers\Admin;

use App\Domain\SupportDesk\AdminInbox;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → Inbox: everything somebody wrote to us, from the app and from the website. */
class InboxController extends Controller
{
    public function index(Request $request): View
    {
        $filter = array_key_exists((string) $request->query('filter'), AdminInbox::FILTERS) ? (string) $request->query('filter') : 'waiting';
        $from = array_key_exists((string) $request->query('from'), AdminInbox::FROM) ? (string) $request->query('from') : null;
        $search = trim((string) $request->query('q', ''));

        return view('admin.inbox.index', [
            'rows' => AdminInbox::page($filter, $from, $search),
            'counts' => AdminInbox::counts($from),
            'filter' => $filter,
            'from' => $from,
            'search' => $search,
        ]);
    }
}
