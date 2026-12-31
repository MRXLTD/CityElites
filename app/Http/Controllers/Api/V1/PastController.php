<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Domain\Identity\MemberCard;
use App\Domain\Identity\PublicProfile;
use App\Domain\Team\Acting;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Http\Request;

class PastController extends Controller
{
    /**
     * A past collaboration
     *
     * What everybody may read about one that took place, guests too: the
     * invitation as it was, who hosted it and who made the content. Its two
     * sides see more on their own page (`mine`).
     *
     * @return array{code: string, title: string, description: string|null, images: list<string>, niches: list<string>, date: string|null, place: string|null, brand: array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, elite: bool}, creator: array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, elite: bool}, open_invitations: int, invitation: string|null, mine: bool}
     */
    public function __invoke(Request $request, Collaboration $collaboration): array
    {
        $c = $collaboration->load('offer.niches.contentNiche', 'brand.user', 'brand.locations', 'influencer.user', 'influencer.socials', 'influencer.locations.location', 'slot', 'location');
        abort_unless($c->status === Status::Completed && ! $c->is_gift, 404);
        $viewer = Acting::viewer($request);
        $mine = $viewer !== null && $c->isParty($viewer);
        if (! self::visible($c) || (! $mine && (Blocks::between($viewer?->id, $c->brand->user_id) || Blocks::between($viewer?->id, $c->influencer->user_id)))) {
            PublicProfile::unavailable();
        }
        // As private as the profiles it stands on (user decision 2026-12-31).
        if (PublicProfile::hidesFrom($c->brand->user, $viewer) || PublicProfile::hidesFrom($c->influencer->user, $viewer)) {
            PublicProfile::refuse();
        }
        $agreed = $c->agreed();
        $open = Offer::query()->openToCreators()->where('brand_profile_id', $c->brand_profile_id);

        return [
            'code' => (string) $c->code,
            'title' => (string) $c->offer->displayName(),
            'description' => blank($agreed['description'] ?? null) ? null : (string) $agreed['description'],
            /** @var list<string> */
            'images' => array_values(array_map('strval', $c->offer->imageUrls())),
            'niches' => $c->offer->niches->map(fn ($n) => (string) $n->contentNiche?->label())->filter()->values()->all(),
            'date' => ($at = $c->checked_in_at ?? $c->slot?->starts_at) === null ? null : (string) $at->toIso8601String(),
            /** Street and city. */
            'place' => $c->location === null ? null : $c->location->label(),
            /** @var array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, rating: float|null, elite: bool} */
            'brand' => MemberCard::brand($c->brand),
            /** @var array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, rating: float|null, elite: bool} */
            'creator' => MemberCard::creator($c->influencer),
            /** How many invitations of this brand are open now, and this one's code while it is one of them. */
            'open_invitations' => (int) (clone $open)->count(),
            'invitation' => (clone $open)->whereKey($c->offer_id)->exists() ? (string) $c->offer->code : null,
            /** One of its two sides is looking: they have a page of their own for it. */
            'mine' => $mine,
        ];
    }

    /** Both profiles are there for everybody. */
    public static function visible(Collaboration $c): bool
    {
        $there = fn (?User $u) => $u !== null && $u->suspended_at === null && $u->paused_at === null;

        return $there($c->brand?->user) && $there($c->influencer?->user) && $c->brand->isApproved();
    }
}
