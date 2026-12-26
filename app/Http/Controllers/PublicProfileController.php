<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /{username}, the one page of the app that may be missing: then the app says "Nobody here" with a 404. */
class PublicProfileController extends Controller
{
    public function show(Request $request, string $username): RedirectResponse|Response
    {
        // /BXXXX and /MXXXX: an account code leads to the profile.
        if (PublicCode::isCode($username)) {
            $owner = User::query()->where('code', $username)->whereIn('account_type', ['brand', 'influencer'])->firstOrFail();

            return redirect('/'.$owner->username, 301);
        }

        // Profiles live in the React app, public to guests too (user decision 2026-12-18).
        $exists = User::query()->where('username', $username)->whereIn('account_type', ['brand', 'influencer'])->whereNull('suspended_at')->whereNull('paused_at')->exists();

        return app(SpaController::class)->page($exists ? 200 : 404);
    }
}
