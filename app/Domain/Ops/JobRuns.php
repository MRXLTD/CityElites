<?php

namespace App\Domain\Ops;

use Cron\CronExpression;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as Task;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** When each of the server's own jobs ran last, and how it went (Admin → Health). */
final class JobRuns
{
    /** What each job is called for people. */
    public const LABELS = [
        'collaborations:sweep' => 'Bookings that wait for time',
        'collaborations:send-reminders' => 'Reminders before a visit',
        'members:sweep-paused' => 'Paused cards',
        'membership:ask-again' => 'Welcome to apply again',
        'messages:email-unread' => 'Emails about unread messages',
        'invitations:announce' => 'Alerts about new invitations',
        'invitations:weekly-email' => 'The weekly email about invitations',
        'announcements:send' => 'Announcements',
        'errors:prune' => 'Old errors',
        'privacy:forget' => 'What the privacy policy promises to forget',
        'uploads:tidy' => 'Photos and files nobody uses any more',
        'plans:sweep' => 'Plans that end',
        'statuses:refresh' => 'Creators’ statuses',
        'socials:refresh' => 'Follower counts',
        'db:backup' => 'Database backup',
    ];

    public static function watch(): void
    {
        $since = [];
        app('events')->listen(ScheduledTaskStarting::class, function (ScheduledTaskStarting $e) use (&$since) {
            $since[self::name($e->task)] = microtime(true);
        });
        app('events')->listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $e) use (&$since) {
            $name = self::name($e->task);
            $code = (int) ($e->task->exitCode ?? 0);
            self::note($name, $code === 0 ? null : "It ended with code {$code}.", (int) round(microtime(true) - ($since[$name] ?? microtime(true))));
        });
        app('events')->listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $e) => self::note(self::name($e->task), $e->exception->getMessage()));
    }

    public static function note(string $name, ?string $problem, ?int $seconds = null): void
    {
        try {
            $now = now();
            DB::table('job_runs')->upsert(
                [['name' => $name, 'ran_at' => $now, 'failed_at' => $problem === null ? null : $now, 'seconds' => $seconds, 'problem' => $problem === null ? null : Str::limit($problem, 480)]],
                'name',
                ['ran_at', 'seconds', 'problem', ...($problem === null ? [] : ['failed_at'])],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<array{name: string, label: string, ran: Carbon|null, due: Carbon, seconds: int|null, problem: string|null, late: bool}> */
    public static function all(): array
    {
        // The schedule is only put together for the console.
        app(Kernel::class)->all();
        $runs = DB::table('job_runs')->get()->keyBy('name');
        $since = ($at = $runs->get('watched-since')?->ran_at) ? Carbon::parse($at) : null;

        return collect(app(Schedule::class)->events())
            ->filter(fn (Task $task) => $task->filtersPass(app()))
            ->map(function (Task $task) use ($runs, $since) {
                $name = self::name($task);
                $run = $runs[$name] ?? null;
                $ran = $run?->ran_at ? Carbon::parse($run->ran_at) : null;
                $due = Carbon::instance((new CronExpression($task->expression))->getPreviousRunDate(now()->toDateTime(), 0, true));

                return [
                    'name' => $name, 'label' => self::LABELS[$name] ?? $name, 'ran' => $ran, 'due' => $due,
                    'seconds' => $run?->seconds, 'problem' => $run?->problem,
                    // Its last turn has gone by for ten minutes and it has not been seen since.
                    'late' => $due->lt(now()->subMinutes(10)) && ($since === null || $due->gt($since)) && ($ran === null || $ran->lt($due)),
                ];
            })->values()->all();
    }

    private static function name(Task $task): string
    {
        if ($task->description) {
            return (string) $task->description;
        }

        return preg_match("/artisan['\"]?\s+(\S+)/", (string) $task->command, $m) ? $m[1] : (string) $task->command;
    }
}
