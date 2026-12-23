<?php

namespace App\Console\Commands;

use App\Domain\Ops\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Nightly: a copy of the database, checked, the last 30 days kept. */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup';

    protected $description = 'Save a checked copy of the database in private storage and clear out copies older than 30 days';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $file = $backup->run();
        } catch (Throwable $e) {
            Log::error('Database backup failed: '.$e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(basename($file).', '.number_format(filesize($file) / 1024).' KB');

        return self::SUCCESS;
    }
}
