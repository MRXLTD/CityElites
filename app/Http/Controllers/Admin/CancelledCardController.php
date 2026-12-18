<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CancelledCard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Cards that were cancelled: who held them, kept for reviewing a later application (read only). */
class CancelledCardController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $cards = CancelledCard::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%$search%")->orWhere('email', 'ilike', "%$search%")
                ->orWhere('card_number', 'ilike', '%'.preg_replace('/\D/', '', $search).'%')->orWhere('username', 'ilike', "%$search%")))
            ->latest('cancelled_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.cancelled.index', ['cards' => $cards, 'search' => $search]);
    }
}
