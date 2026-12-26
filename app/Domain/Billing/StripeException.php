<?php

namespace App\Domain\Billing;

use RuntimeException;
use Throwable;

/** What Stripe refused, in its own words: for the admin and the error log, never for a brand. */
class StripeException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status, public readonly ?string $reason = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** The thing isn't there: deleted, or made in another account. */
    public function isMissing(): bool
    {
        return $this->status === 404 || $this->reason === 'resource_missing';
    }
}
