<?php

namespace App\Domain\Social;

use RuntimeException;

/** Why a lookup produced no number. Messages never contain proxy credentials. */
class FetchFailed extends RuntimeException
{
    /** The platform clearly says there is no such account (or it hides the count). */
    public const NOT_FOUND = 'not_found';

    /** Transient or unrecognised page: retry later, change nothing. */
    public const UNAVAILABLE = 'unavailable';

    /** Login wall, captcha, blank page or 429: stop this platform for the run. */
    public const BLOCKED = 'blocked';

    public function __construct(public readonly string $kind, string $message = '')
    {
        parent::__construct($message ?: $kind);
    }

    public function stopsRun(): bool
    {
        return $this->kind === self::BLOCKED;
    }
}
