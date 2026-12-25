<?php

namespace App\Domain\Membership;

use RuntimeException;

class MembershipException extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidInvite(): self
    {
        return new self('invalid_invite', 'This invitation link is not valid any more.');
    }

    public static function emailTaken(): self
    {
        return new self('email_taken', 'An account with this email address already exists.');
    }

    public static function anotherOpen(): self
    {
        return new self('another_open', 'The same email address has a newer request in the queue.');
    }

    public static function undecidedBrand(): self
    {
        return new self('undecided_brand', 'This brand is waiting for an answer. Approve or decline it first.');
    }

    public static function notReviewable(): self
    {
        return new self('not_reviewable', 'This request has already been dealt with.');
    }
}
