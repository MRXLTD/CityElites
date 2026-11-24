<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What admins did, newest first. Read only. */
class LogController extends Controller
{
    public function index(Request $request): View
    {
        $admin = (int) $request->integer('admin');
        $search = trim($request->string('q')->toString());

        return view('admin.log.index', [
            'actions' => AdminAction::query()
                ->when($admin, fn ($q) => $q->where('admin_user_id', $admin))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $q->where(fn ($w) => $w->where('subject_code', strtoupper($search))->orWhere('subject_label', 'ilike', $like)->orWhere('action', 'ilike', $like));
                })
                ->latest('id')->paginate(50)->withQueryString(),
            'admins' => User::query()->where('account_type', 'admin')->orderBy('name')->pluck('name', 'id'),
            'admin' => $admin,
            'search' => $search,
        ]);
    }
}
