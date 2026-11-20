<?php

namespace App\Domain\Social;

interface FollowerFetcher
{
    /**
     * Current follower/subscriber count for a normalised handle.
     *
     * @throws FetchFailed
     */
    public function followers(string $handle): int;
}
