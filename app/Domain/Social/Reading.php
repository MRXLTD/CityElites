<?php

namespace App\Domain\Social;

/** What a public profile page says: how many follow it (null where the platform hides that) and its bio. */
final class Reading
{
    public function __construct(public readonly ?int $followers, public readonly ?string $bio = null) {}

    /** @throws FetchFailed where the count is hidden: it counts as 0 */
    public function count(): int
    {
        return $this->followers ?? throw new FetchFailed(FetchFailed::NOT_FOUND, 'The follower count is hidden');
    }
}
