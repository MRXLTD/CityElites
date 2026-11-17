<?php

namespace App\Domain\Messaging;

use RuntimeException;

class MessagingException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
