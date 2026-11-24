<?php

namespace App\Services;

use App\Support\AppSettings;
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
        private readonly ?string $envPath = null,
        private readonly ?string $backupDir = null,
    ) {
    }

    /** The backups live beside nothing else; a test with its own file keeps its own folder. */
    private function backupDir(): string
    {
        return $this->backupDir ?? ($this->envPath ? $this->envPath.'-backups' : storage_path('app/'.self::BACKUP_SUBDIR));
    }

    /** The sandbox runs this checkout: it must never write the live .env. */
    private function refuseInSandbox(): void
    {
        if (! $this->envPath && filled(config('app.spa_build'))) {
            throw new RuntimeException('The sandbox shares the live .env, so it cannot be changed here.');
        }
    }

    /** A whole .env, not a fragment that would leave the site without a key or a database. */
    private function isComplete(string $path): bool
    {
        $contents = File::get($path);

        return (bool) preg_match('/^APP_KEY=.+/m', $contents) && (bool) preg_match('/^DB_DATABASE=.+/m', $contents);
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
                'value' => $this->valueOf($matches[2]),
            ];
        })->all();
    }

    /**
     * Groups keys the way the .env file itself separates them: by blank
     * lines. The comment lines above a block are its description; the title
     * comes from its first key.
     *
     * @return list<array{title: string, description: string, pairs: list<array{key: string, value: string}>}>
     */
    public function groupedPairs(): array
    {
        $groups = [];
        $pairs = [];
        $comments = [];

        $flush = function () use (&$groups, &$pairs, &$comments) {
            if ($pairs !== []) {
                $groups[] = [
                    'title' => AppSettings::title($pairs[0]['key']),
                    'description' => implode(' ', $comments),
                    'pairs' => $pairs,
                ];
            }
            $pairs = [];
            $comments = [];
        };

        foreach ($this->read() as $entry) {
            if ($entry['type'] === 'blank') {
                $flush();
            } elseif ($entry['type'] === 'comment') {
                $text = trim(ltrim(trim($entry['raw']), '#'));
                // A commented-out key is not a description.
                if (! preg_match('/^[A-Z][A-Z0-9_]*=/', $text)) {
                    $comments[] = $text;
                }
            } elseif ($entry['type'] === 'pair') {
                $pairs[] = ['key' => $entry['key'], 'value' => $entry['value']];
            }
        }

        $flush();

        return $groups;
    }

    /** @return array<string, string> every key and its current value */
    public function values(): array
    {
        return collect($this->read())->where('type', 'pair')->pluck('value', 'key')->all();
    }

    /**
     * @param  array<string, string>  $updates  key => new value
     * @return string the backup's path ('' when nothing changed)
     */
    public function write(array $updates): string
    {
        $this->refuseInSandbox();

        $lines = $this->read();
        $current = collect($lines)->where('type', 'pair')->pluck('value', 'key')->all();

        // Only what changed: every other line keeps its exact spelling, quotes and inline comment.
        $updates = array_filter($updates, fn (string $value, string $key) => ! array_key_exists($key, $current) || $current[$key] !== $value, ARRAY_FILTER_USE_BOTH);
        if ($updates === []) {
            return '';
        }

        $backupPath = $this->backup();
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

        File::put($this->path(), rtrim(implode(PHP_EOL, $newLines)).PHP_EOL);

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
        $dir = $this->backupDir();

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
        $dir = $this->backupDir();

        if (! File::isDirectory($dir)) {
            return [];
        }

        return collect(File::files($dir, true))
            ->filter(fn ($file) => $this->isComplete($file->getPathname()))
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

        $dir = $this->backupDir();
        $backupPath = $dir.'/'.$safeName;

        if (! File::exists($backupPath) || dirname(realpath($backupPath)) !== realpath($dir)) {
            throw new RuntimeException('Backup not found.');
        }

        $this->refuseInSandbox();
        if (! $this->isComplete($backupPath)) {
            throw new RuntimeException('That backup is not a whole .env (no APP_KEY or database), so it was not restored.');
        }

        // Symmetric safety net — restoring also snapshots whatever's
        // live right now, so a bad restore is itself undoable.
        $this->backup();

        File::copy($backupPath, $this->path());

        $this->clearConfigCache();
    }

    /** The value of a `KEY=` line: without an inline comment, unquoted. */
    private function valueOf(string $raw): string
    {
        $raw = trim($raw);

        if (preg_match('/^("(?:\\\\.|[^"\\\\])*"|\'[^\']*\')\s*(#.*)?$/', $raw, $m)) {
            return $this->unquote($m[1]);
        }
        if (str_starts_with($raw, '#')) {
            return '';
        }

        return $this->unquote(rtrim((string) preg_replace('/\s+#.*$/', '', $raw)));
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
