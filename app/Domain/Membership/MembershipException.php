<?php

namespace App\Domain\Membership;

use RuntimeException;

class MembershipException extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function emailTaken(): self
    {
        return new self('email_taken', w('An account with this email address already exists.'));
    }

    public static function anotherOpen(): self
    {
        return new self('another_open', w('The same email address has a newer request in the queue.'));
    }

    public static function tooSoon(): self
    {
        return new self('too_soon', w('You can’t ask again yet.'));
    }

    public static function undecidedBrand(): self
    {
        return new self('undecided_brand', w('This brand is waiting for an answer. Approve or decline it first.'));
    }

    public static function notReviewable(): self
    {
        return new self('not_reviewable', w('This request has already been dealt with.'));
    }
}
