<?php

namespace App\Domain\Billing;

/** How often a plan is paid: every month, or once a year for less (user decision 2026-12-30). */
enum Period: string
{
    case Month = 'month';
    case Year = 'year';

    public function months(): int
    {
        return $this === self::Year ? 12 : 1;
    }

    /** "a month", "a year". */
    public function words(): string
    {
        return 'a '.$this->value;
    }
}
