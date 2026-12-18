<?php

namespace App\Console\Commands;

use App\Domain\Membership\Leaving;
use Illuminate\Console\Command;

/** Daily: a week before a year paused, warn by email; at a year, cancel the card. */
class SweepPausedMembers extends Command
{
    protected $signature = 'members:sweep-paused';

    protected $description = 'Warn paused members a week before their card is cancelled, then cancel it after a year paused';

    public function handle(Leaving $leaving): int
    {
        $done = $leaving->sweep();
        $this->info("Warned {$done['warned']}, cancelled {$done['cancelled']}.");

        return self::SUCCESS;
    }
}
