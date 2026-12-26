<?php

namespace App\Http\Controllers;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Team\Acting;
use App\Models\Offer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old links to the React app used numeric IDs (/bookings/12, /discover/7),
 * and Discover used to live at /explore.
 * They now use public codes; this sends the old form to the new one.
 * Booking codes are only revealed to the two parties.
 */
class LinkRedirectController extends Controller
{
    public function numeric(Request $request, string $section, int $id, ?string $rest = null): RedirectResponse
    {
        $code = null;
        $section = $section === 'explore' ? 'discover' : $section;
        if (in_array($section, ['discover', 'invitations'], true)) {
            $code = Offer::query()->whereKey($id)->value('code');
        } elseif ($user = $request->user()) {
            $c = Collaboration::query()->with('brand', 'influencer')->find($id);
            if ($c && ($user->id === $c->influencerUserId() || Acting::seats($user)->contains('brand_profile_id', $c->brand_profile_id))) {
                $code = $c->code;
            }
        }

        return redirect($code ? "/{$section}/{$code}".($rest ? "/{$rest}" : '') : "/{$section}", 301);
    }

    /** Discover moved from /explore to /discover (invitation codes carry over). */
    public function explore(?string $rest = null): RedirectResponse
    {
        return redirect('/discover'.($rest !== null && $rest !== '' ? '/'.$rest : ''), 301);
    }

    public function member(string $username): RedirectResponse
    {
        return redirect('/'.$username, 301);
    }
}
