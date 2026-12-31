<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerSocial;
use App\Models\Offer;

/** What has come of an invitation, from being seen to the people it reached (user decision 2026-12-31). */
final class InvitationResults
{
    /** Bookings that took place, or a gift that arrived. */
    private const CAME = [Status::CheckedIn, Status::Delivered, Status::Completed, Status::NotDelivered];

    /** @return array{seen: int, requests: int, visits: int, audience: int} */
    public static function of(Offer $offer): array
    {
        $came = fn () => $offer->collaborations()->whereIn('status', array_map(fn (Status $s) => $s->value, self::CAME));

        return [
            'seen' => $offer->views()->count(),
            // Asked by creators, however it ended; walk-ins never asked.
            'requests' => $offer->collaborations()->where('initiated_by', 'influencer')->where('walk_in', false)->count(),
            'visits' => $came()->count(),
            // Each creator once, on every platform.
            'audience' => (int) InfluencerSocial::query()->whereIn('influencer_profile_id', $came()->select('influencer_profile_id'))->sum('following_count'),
        ];
    }
}
