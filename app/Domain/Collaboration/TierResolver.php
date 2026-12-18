<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerProfile;

/** A creator's status (Reputation::STATUSES), as the card and Instant Book read it. */
interface TierResolver
{
    /** One of: member, insider, club, city_elite. */
    public function tierFor(InfluencerProfile $creator): string;
}
