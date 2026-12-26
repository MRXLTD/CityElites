<?php

namespace App\Domain\Social;

interface FollowerFetcher
{
    /**
     * The public page of a normalised handle: its follower or subscriber count.
     *
     * @throws FetchFailed
     */
    public function read(string $handle): Reading;
}
