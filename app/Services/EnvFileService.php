<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Backing service for the admin "System Settings" page — reads/rewrites the
 * app's own .env file directly. High blast-radius by nature (a bad DB_* or
 * APP_KEY value can take the whole site down, and the file itself holds raw
 * secrets), so every write goes through write() below, which unconditionally
 * snapshots the current file to storage/app/env-backups/ first — that backup
 * is the actual safety net (SSH is the only way to restore if a change
 * breaks booting the app enough to reach this page again).
 */
class EnvFileService
{
    private const BACKUP_SUBDIR = 'env-backups';

    public function __construct(
        private readonly ?string $envPath = null
    ) {
    }

    public function path(): string
    {
        return $this->envPath ?? base_path('.env');
    }

    /**
     * @return list<array{type: string, raw: string, key: ?string, value: ?string}>
     */
    public function read(): array
    {
        $path = $this->path();

        abort_unless(File::exists($path), 404, 'Env file not found.');

        $lines = preg_split('/\r\n|\r|\n/', File::get($path));

        return collect($lines)->map(function (string $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                return ['type' => 'blank', 'raw' => $line, 'key' => null, 'value' => null];
            }

            if (str_starts_with($trimmed, '#')) {
                return ['type' => 'comment', 'raw' => $line, 'key' => null, 'value' => null];
            }

            if (! str_contains($trimmed, '=') || ! preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$/', $trimmed, $matches)) {
                return ['type' => 'other', 'raw' => $line, 'key' => null, 'value' => null];
            }

            return [
                'type' => 'pair',
                'raw' => $line,
                'key' => $matches[1],
                'value' => $this->unquote(trim($matches[2])),
            ];
        })->all();
    }

    /**
     * Groups keys the same way the .env file already visually groups
     * them — by the blank lines that already separate its own sections
     * (APP, DB, MAIL, ...) — rather than introducing a second, separate
     * grouping scheme the file's own author never expressed. Each group
     * still lists its keys as individual fields; only the section
     * boundary/heading is derived here, nothing about editing a single
     * key at a time changes.
     *
     * @return list<array{title: string, pairs: list<array{key: string, value: string}>}>
     */
    public function groupedPairs(): array
    {
        $groups = [];
        $currentPairs = [];
        $pendingTitle = null;

        $flush = function () use (&$groups, &$currentPairs, &$pendingTitle) {
            if ($currentPairs === []) {
                $pendingTitle = null;

                return;
            }

            $groups[] = [
                'title' => $pendingTitle ?? $this->titleFromKeys(array_column($currentPairs, 'key')),
                'pairs' => $currentPairs,
            ];

            $currentPairs = [];
            $pendingTitle = null;
        };

        foreach ($this->read() as $entry) {
            if ($entry['type'] === 'blank') {
                $flush();

                continue;
            }

            if ($entry['type'] === 'comment' && $pendingTitle === null && $currentPairs === []) {
                $pendingTitle = ltrim($entry['raw'], "# \t");

                continue;
            }

            if ($entry['type'] === 'pair') {
                $currentPairs[] = ['key' => $entry['key'], 'value' => $entry['value']];
            }
        }

        $flush();

        return $groups;
    }

    /**
     * Falls back to the keys' own shared prefix (e.g. DB_CONNECTION/
     * DB_HOST/DB_PASSWORD -> "DB") when a block has no leading comment
     * to use as its title.
     */
    private function titleFromKeys(array $keys): string
    {
        $prefixes = array_unique(array_map(fn (string $key) => explode('_', $key)[0], $keys));

        return count($prefixes) === 1 ? $prefixes[0] : 'General';
    }

    /**
     * @param  array<string, string>  $updates  key => new value
     */
    public function write(array $updates): string
    {
        $backupPath = $this->backup();

        $lines = $this->read();
        $seen = [];

        $newLines = array_map(function (array $entry) use ($updates, &$seen) {
            if ($entry['type'] !== 'pair' || ! array_key_exists($entry['key'], $updates)) {
                return $entry['raw'];
            }

            $seen[$entry['key']] = true;

            return $entry['key'].'='.$this->quote($updates[$entry['key']]);
        }, $lines);

        foreach ($updates as $key => $value) {
            if (! isset($seen[$key])) {
                $newLines[] = $key.'='.$this->quote($value);
            }
        }

        File::put($this->path(), implode(PHP_EOL, $newLines).PHP_EOL);

        $this->clearConfigCache();

        return $backupPath;
    }

    /**
     * Filename deliberately has no leading dot — Filesystem::files()
     * (used by backups() below) excludes dotfiles by default, which
     * silently made every backup invisible to that listing before this
     * was caught. uniqid() guards against a same-second collision (e.g.
     * write() immediately followed by restore()'s own safety-net
     * backup() call) — without it, two backups within the same second
     * would share a filename and the second write would silently
     * clobber the first, destroying the exact backup a fast "undo" was
     * relying on.
     */
    public function backup(): string
    {
        $dir = storage_path('app/'.self::BACKUP_SUBDIR);

        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $backupPath = $dir.'/env-'.now()->format('Ymd_His').'-'.uniqid().'.bak';

        File::copy($this->path(), $backupPath);

        return $backupPath;
    }

    /**
     * Best-effort — a fresh install with no cached config has nothing to
     * clear, and this must never block or fail an otherwise-successful
     * .env write over that.
     */
    private function clearConfigCache(): void
    {
        try {
            Artisan::call('config:clear');
        } catch (\Throwable) {
        }
    }

    /**
     * @return list<array{name: string, path: string, created_at: \Illuminate\Support\Carbon}>
     */
    public function backups(): array
    {
        $dir = storage_path('app/'.self::BACKUP_SUBDIR);

        if (! File::isDirectory($dir)) {
            return [];
        }

        return collect(File::files($dir, true))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'path' => $file->getPathname(),
                'created_at' => \Illuminate\Support\Carbon::createFromTimestamp($file->getMTime()),
            ])
            ->values()
            ->all();
    }

    public function restore(string $filename): void
    {
        // Never trust a client-supplied filename as a path — only allow a
        // bare filename actually present in the backups directory, same
        // "never trust client-supplied geometry/paths outright" precedent
        // as the rest of this app's upload endpoints.
        $safeName = basename($filename);

        $dir = storage_path('app/'.self::BACKUP_SUBDIR);
        $backupPath = $dir.'/'.$safeName;

        if (! File::exists($backupPath) || dirname(realpath($backupPath)) !== realpath($dir)) {
            throw new RuntimeException('Backup not found.');
        }

        // Symmetric safety net — restoring also snapshots whatever's
        // live right now, so a bad restore is itself undoable.
        $this->backup();

        File::copy($backupPath, $this->path());

        $this->clearConfigCache();
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            $inner = substr($value, 1, -1);

            return str_replace(['\\"', '\\\\'], ['"', '\\'], $inner);
        }

        if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    private function quote(string $value): string
    {
        if ($value === '' || preg_match('/[\s#"\'$]/', $value)) {
            $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

            return '"'.$escaped.'"';
        }

        return $value;
    }
}
