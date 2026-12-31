<?php

namespace App\Domain\Billing;

use Illuminate\Support\Carbon;

/** What a brand is on right now, why, and until when (null = it goes on). */
final readonly class CurrentPlan
{
    public function __construct(
        public Plan $plan,
        /** subscription, a reason of PlanGrant, or free */
        public string $source,
        public ?Carbon $until = null,
    ) {}

    public function isFreeTime(): bool
    {
        return in_array($this->source, ['welcome', 'referral', 'gift', 'notice', 'set'], true);
    }
}
