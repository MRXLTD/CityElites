<?php

namespace App\Domain\Collaboration;

use App\Models\InfluencerProfile;

class BasicTierResolver implements TierResolver
{
    public function tierFor(InfluencerProfile $creator): string
    {
        return Reputation::forCreator($creator)['status'];
    }
}
