<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerProfile;

/** Membership tiers arrive in a later phase; until then everyone is a Member. */
interface TierResolver
{
    /** One of: member, insider, icon. */
    public function tierFor(InfluencerProfile $creator): string;
}
