<?php

namespace App\Http\Middleware;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Team\Acting;
use App\Domain\Team\TeamException;
use App\Domain\Team\TeamMember;
use App\Models\BrandLocation;
use App\Models\Offer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whoever works for a brand acts as the brand from here on (Domain\Team\Acting).
 * The apps say which one they show in `X-Brand`, so that a second tab or phone
 * never does something for the wrong brand. What a link leads to may belong to
 * another brand of the same person: then the app hears which (`other_brand`)
 * and changes over; a picture, which can't send the header, is simply shown.
 */
class ActForBrand
{
    /** What is about the person, not about the brand shown. */
    private const PERSONAL = ['api.v1.me', 'api.v1.me.brand', 'api.v1.me.brands.store', 'api.v1.auth.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $login = $request->user();
        if (! $login?->isBrandSide()) {
            return $next($request);
        }

        $asked = strtoupper((string) $request->header('X-Brand'));
        $acting = Acting::begin($login, $asked);
        if (! $request->routeIs(self::PERSONAL)) {
            if ($asked !== '' && $acting->account->code !== $asked) {
                throw TeamException::brandGone();
            }
            $belongs = self::brandOf($request);
            if ($belongs !== null && $belongs !== $acting->seat?->brand_profile_id
                && $other = Acting::seats($login)->first(fn (TeamMember $s) => $s->brand_profile_id === $belongs)) {
                if ($asked !== '') {
                    throw TeamException::otherBrand((string) $other->brand->user->code, (string) $other->brand->business_name);
                }
                $acting = Acting::as($login, $other);
            }
        }

        if (! $acting->account->is($login)) {
            if (($token = $login->currentAccessToken()) instanceof PersonalAccessToken) {
                $acting->account->withAccessToken($token);
            }
            Auth::setUser($acting->account);
        }

        return $next($request);
    }

    /** Whose the thing in the address is. */
    private static function brandOf(Request $request): ?int
    {
        foreach ($request->route()?->parameters() ?? [] as $thing) {
            $brand = match (true) {
                $thing instanceof Collaboration => $thing->brand_profile_id,
                $thing instanceof CollabMessage => $thing->collaboration?->brand_profile_id,
                $thing instanceof Offer => $thing->campaign?->brand_profile_id,
                $thing instanceof OfferSlot => $thing->offer?->campaign?->brand_profile_id,
                $thing instanceof BrandLocation => $thing->brand_profile_id,
                default => null,
            };
            if ($brand !== null) {
                return (int) $brand;
            }
        }

        return null;
    }
}
