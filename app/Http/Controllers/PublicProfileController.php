<?php

namespace App\Http\Controllers;

use App\Domain\Site\LinkPreview;
use App\Models\CancelledCard;
use App\Models\User;
use App\Support\PublicCode;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /{username}, the one page of the app that may be missing: then the app says "Page not found" with a 404. */
class PublicProfileController extends Controller
{
    public function show(Request $request, string $username): RedirectResponse|Response
    {
        // /BXXXX and /MXXXX: an account code leads to the profile.
        if (PublicCode::isCode($username)) {
            $owner = User::query()->where('code', $username)->whereIn('account_type', ['brand', 'influencer'])->first();
            abort_unless($owner || CancelledCard::wasAt($username), 404);
            if ($owner) {
                return redirect('/'.$owner->username, 301);
            }
        }

        // Profiles live in the React app, public to guests too (user decision 2026-12-18).
        // Private ones and those not available now have a page that says so; only nobody at all is a 404 (user decision 2026-12-31).
        $user = User::query()->where('username', $username)->whereIn('account_type', ['brand', 'influencer'])->first();
        $page = app(SpaController::class)->page($user || CancelledCard::wasAt($username) ? 200 : 404);

        return $user && LinkPreview::shows($user) ? $page : $page->header('X-Robots-Tag', 'noindex');
    }
}
