<?php

namespace App\Domain\Ops;

use App\Domain\Notices\AdminAlerts;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Errors of the server, the website and the iPhone app, collected in the admin
 * by kind (user decision 2026-12-25: no outside company). A new kind, or one
 * that was settled and is back, is emailed once. Kept for 90 days; never a
 * member's words, addresses or a page's query string.
 */
final class ErrorLog
{
    /** Not a fault of ours: lost connections, closed pages, browser add-ons. */
    private const NOISE = '/ResizeObserver loop|^Script error|Failed to fetch|Load failed|NetworkError|network connection was lost|AbortError|The operation was aborted|-extension:\/\//i';

    private static bool $busy = false;

    /** Every fault Laravel reports comes by here (bootstrap/app.php). */
    public static function server(Throwable $e): void
    {
        // The values of a failed query are members' data.
        $message = $e instanceof QueryException ? (string) $e->getPrevious()?->getMessage() : $e->getMessage();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        self::record('server', class_basename($e).': '.($message !== '' ? $message : 'no message'), self::inApp($e->getFile()).':'.$e->getLine(), [
            'trace' => self::trace($e),
            'request' => $request ? $request->method().' '.self::withoutTokens('/'.ltrim($request->path(), '/')) : 'command: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3)),
            'member' => $request?->user()?->code,
        ], self::version());
    }

    /**
     * An error in a browser or on an iPhone.
     *
     * @param  array{message: string, stack?: ?string, page?: ?string, version?: ?string, device?: ?string}  $data
     */
    public static function client(string $source, array $data, ?User $user): void
    {
        $stack = (string) ($data['stack'] ?? '');
        if (preg_match(self::NOISE, $data['message'].' '.$stack) === 1) {
            return;
        }
        // The first line of the stack that is ours, without the build's file hash, tells two kinds apart.
        $place = (string) collect(explode("\n", $stack))->first(fn (string $line) => str_contains($line, '/app/assets/') || str_starts_with(trim($line), 'App +'));
        $place = trim((string) preg_replace(['/\?.*?(?=[:)]|$)/', '/https?:\/\/[^\/]+/', '/-[A-Za-z0-9_-]{8}(?=\.js)/'], '', $place));

        self::record($source, $data['message'], $place !== '' ? $place : self::withoutTokens((string) ($data['page'] ?? '')), [
            'trace' => array_slice(array_filter(array_map('trim', explode("\n", $stack))), 0, 25),
            'request' => isset($data['page']) ? self::withoutTokens((string) $data['page']) : null,
            'device' => $data['device'] ?? null,
            'member' => $user?->code,
        ], $data['version'] ?? null);
    }

    /** @param array<string, mixed> $sample */
    private static function record(string $source, string $title, string $place, array $sample, ?string $version): void
    {
        // Whatever goes wrong in here never becomes a second error, or a loop.
        if (self::$busy) {
            return;
        }
        self::$busy = true;
        try {
            $title = Str::limit(trim((string) preg_replace('/\s+/', ' ', $title)), 490);
            $fingerprint = sha1($source.'|'.self::general($title).'|'.preg_replace('/:\d+(:\d+)?\)?$/', '', $place));
            $known = ErrorReport::query()->where('fingerprint', $fingerprint)->first(['id', 'resolved_at']);

            DB::statement(
                'INSERT INTO error_reports (fingerprint, source, title, place, count, version, sample, first_seen_at, last_seen_at) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?)
                 ON CONFLICT (fingerprint) DO UPDATE SET count = error_reports.count + 1, title = EXCLUDED.title, place = EXCLUDED.place, version = EXCLUDED.version, sample = EXCLUDED.sample, last_seen_at = EXCLUDED.last_seen_at, resolved_at = NULL',
                [$fingerprint, $source, $title, Str::limit($place, 290), $version ? Str::limit($version, 28, '') : null, json_encode(array_filter($sample), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), now(), now()],
            );

            if ($known === null || $known->resolved_at !== null) {
                RateLimiter::attempt('error-emails', (int) config('notices.error_emails_per_hour'), function () use ($fingerprint, $known) {
                    AdminAlerts::error(ErrorReport::query()->where('fingerprint', $fingerprint)->firstOrFail(), $known !== null);
                }, 3600);
            }
        } catch (Throwable $e) {
            Log::warning('An error could not be collected: '.$e->getMessage());
        } finally {
            self::$busy = false;
        }
    }

    /** One-time links carry their token in the path: /login/link/…; nothing after a question mark either. */
    private static function withoutTokens(string $path): string
    {
        return (string) preg_replace(['/[?#].*$/', '~/[^/]{20,}~'], ['', '/…'], $path);
    }

    /** Numbers, ids and quoted values differ from time to time; the error is the same. */
    private static function general(string $title): string
    {
        return (string) preg_replace(['/"[^"]*"/', "/'[^']*'/", '/\b[0-9a-f]{8,}\b/i', '/\d+/'], ['"…"', "'…'", '#', '#'], $title);
    }

    /** @return list<string> the way through our own code, the nearest first */
    private static function trace(Throwable $e): array
    {
        $lines = [self::inApp($e->getFile()).':'.$e->getLine()];
        foreach ($e->getTrace() as $step) {
            if (isset($step['file']) && ! str_contains($step['file'], '/vendor/')) {
                $lines[] = self::inApp($step['file']).':'.($step['line'] ?? '?').' '.class_basename((string) ($step['class'] ?? '')).($step['type'] ?? '').$step['function'];
            }
        }

        return array_slice(array_values(array_unique($lines)), 0, 25);
    }

    private static function inApp(string $file): string
    {
        return str_replace(base_path().'/', '', $file);
    }

    private static function version(): ?string
    {
        $file = base_path('VERSION');

        return is_readable($file) ? trim((string) file_get_contents($file)) : null;
    }

    /** Old ones go; so does a settled one after a month. */
    public static function prune(): int
    {
        return ErrorReport::query()->where('last_seen_at', '<', now()->subDays((int) config('notices.errors_kept_days')))
            ->orWhere('resolved_at', '<', now()->subDays(30))->delete();
    }
}
