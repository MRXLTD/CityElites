<?php

namespace App\Domain\Social;

use App\Models\InfluencerSocial;

/**
 * Sandbox: a stable made-up count per handle ("nobody*" handles do not exist), and
 * a bio with the code of whoever says the account is theirs (not for "shy*").
 */
class FakeFetcher implements FollowerFetcher
{
    public function read(string $handle): Reading
    {
        if (str_starts_with($handle, 'nobody')) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account');
        }

        $codes = str_starts_with($handle, 'shy') ? collect() : InfluencerSocial::query()->whereRaw('lower(username) = ?', [$handle])->pluck('influencer_profile_id')->unique()
            ->map(fn ($id) => AccountProof::code((int) $id));

        return new Reading(2000 + (crc32($handle) % 90000), trim('Food, coffee and weekends away. '.$codes->implode(' ')));
    }
}
