<?php

namespace App\Domain\Trust;

use RuntimeException;

class ReportException extends RuntimeException
{
    public static function decided(): self
    {
        return new self('This report has already been decided.');
    }
}
