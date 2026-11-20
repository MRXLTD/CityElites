<?php

namespace App\Console\Commands;

use App\Domain\Collaboration\CollaborationMachine;
use Illuminate\Console\Command;

class SweepCollaborations extends Command
{
    protected $signature = 'collaborations:sweep';

    protected $description = 'Flag no-shows, expire stale requests and auto-release unanswered deliveries';

    public function handle(CollaborationMachine $machine): int
    {
        $counts = $machine->sweep();
        $this->info(sprintf('no-shows: %d, expired: %d, lapsed reschedules: %d, auto-released: %d', $counts['no_show'], $counts['expired'], $counts['reschedules_lapsed'], $counts['auto_released']));

        return self::SUCCESS;
    }
}
