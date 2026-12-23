<?php

namespace App\Domain\Ops;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * The nightly copy of the database (`db:backup`, 23:30 UTC). The server's own
 * backup does not know this PostgreSQL database, but it does take the site's
 * files just after midnight, so a copy kept in storage goes along with it.
 *
 * A copy counts only once pg_restore can read it and finds the members in it;
 * until then it is a `.partial`. Clearing out touches nothing but its own
 * `nightly-*.dump` files: copies made by hand stay.
 */
class DatabaseBackup
{
    public const KEEP_DAYS = 30;

    /** Never fewer than this many, however old they are. */
    public const KEEP_AT_LEAST = 7;

    /** A night and a bit: older than this, the last one was missed. */
    public const STALE_HOURS = 26;

    /** @return string the new file's path */
    public function run(): string
    {
        $db = config('database.connections.'.config('database.default'));
        $dir = $this->dir();
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('The backup folder cannot be made.');
        }

        $file = $dir.'/nightly-'.now()->format('Ymd-His').'.dump';
        $partial = $file.'.partial';

        try {
            // Private from the first byte: it holds every member's details.
            if (! touch($partial) || ! chmod($partial, 0600)) {
                throw new RuntimeException('The backup file cannot be written.');
            }

            // The password goes in the environment, never on the command line.
            $dump = Process::timeout(900)->env(['PGPASSWORD' => (string) $db['password']])->run([
                'pg_dump', '--format=custom', '--no-password',
                '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'],
                '--file='.$partial, (string) $db['database'],
            ]);
            if ($dump->failed()) {
                throw new RuntimeException('pg_dump failed: '.trim($dump->errorOutput()));
            }

            $list = Process::timeout(120)->run(['pg_restore', '--list', $partial]);
            if ($list->failed() || ! str_contains($list->output(), 'TABLE DATA public users ')) {
                throw new RuntimeException('The backup cannot be read back: '.trim($list->errorOutput()));
            }

            if (! rename($partial, $file)) {
                throw new RuntimeException('The backup could not be put in place.');
            }
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }

        $this->clearOld();

        return $file;
    }

    /** @return array{at: Carbon, bytes: int, kept: int}|null the newest nightly copy */
    public function latest(): ?array
    {
        $files = $this->files();

        return $files === [] ? null : [
            'at' => Carbon::createFromTimestamp((int) filemtime($files[0])),
            'bytes' => (int) filesize($files[0]),
            'kept' => count($files),
        ];
    }

    public function isStale(): bool
    {
        $latest = $this->latest();

        return $latest === null || $latest['at']->lt(now()->subHours(self::STALE_HOURS));
    }

    private function clearOld(): void
    {
        $before = now()->subDays(self::KEEP_DAYS)->getTimestamp();
        foreach (array_slice($this->files(), self::KEEP_AT_LEAST) as $file) {
            if (filemtime($file) < $before) {
                unlink($file);
            }
        }
    }

    /** @return list<string> newest first (the name carries the time) */
    private function files(): array
    {
        $files = glob($this->dir().'/nightly-*.dump') ?: [];
        rsort($files);

        return $files;
    }

    private function dir(): string
    {
        return (string) config('app.backup_path');
    }
}
