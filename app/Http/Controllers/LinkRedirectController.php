<?php

namespace App\Http\Controllers;

use App\Domain\Collaboration\Collaboration;
use App\Models\Offer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old links to the React app used numeric IDs (/bookings/12, /explore/7).
 * They now use public codes; this sends the old form to the new one.
 * Booking codes are only revealed to the two parties.
 */
class LinkRedirectController extends Controller
{
    public function numeric(Request $request, string $section, int $id, ?string $rest = null): RedirectResponse
    {
        $code = null;
        if (in_array($section, ['explore', 'invitations'], true)) {
            $code = Offer::query()->whereKey($id)->value('code');
        } elseif ($user = $request->user()) {
            $c = Collaboration::query()->with('brand', 'influencer')->find($id);
            if ($c && in_array($user->id, [$c->brandUserId(), $c->influencerUserId()], true)) {
                $code = $c->code;
            }
        }

        return redirect($code ? "/{$section}/{$code}".($rest ? "/{$rest}" : '') : "/{$section}", 301);
    }

    public function member(string $username): RedirectResponse
    {
        return redirect('/'.$username, 301);
    }
}
