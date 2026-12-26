<?php

namespace App\Domain\Social;

/** Sandbox: a stable made-up count per handle ("nobody*" handles do not exist). */
class FakeFetcher implements FollowerFetcher
{
    public function read(string $handle): Reading
    {
        if (str_starts_with($handle, 'nobody')) {
            throw new FetchFailed(FetchFailed::NOT_FOUND, 'No such account');
        }

        return new Reading(2000 + (crc32($handle) % 90000));
    }
}
