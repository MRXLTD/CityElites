<?php

namespace App\Console\Commands;

use App\Domain\Billing\PlanSweep;
use Illuminate\Console\Command;

/** Daily: tell brands whose free time ends, and read every subscription again. */
class SweepPlans extends Command
{
    protected $signature = 'plans:sweep';

    protected $description = 'Tell brands that their free time on a plan ends or has ended, and read their subscriptions again';

    public function handle(PlanSweep $sweep): int
    {
        $done = $sweep->run();
        $this->info("Warned {$done['warned']}, ended {$done['ended']}, read {$done['read']}.");

        return self::SUCCESS;
    }
}
