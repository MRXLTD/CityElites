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
        $this->info(collect($counts)->map(fn (int $n, string $what) => str_replace('_', ' ', $what).": {$n}")->implode(', '));

        return self::SUCCESS;
    }
}
