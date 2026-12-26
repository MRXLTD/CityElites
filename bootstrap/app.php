<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Run every minute by the site user's crontab (schedule:run).
    ->withSchedule(function (Schedule $schedule): void {
        // Bookings: no-shows, expiry, auto-release (docs/architecture/collaboration.md), then the reminders.
        $schedule->command('collaborations:sweep')->hourly()->withoutOverlapping();
        $schedule->command('collaborations:send-reminders')->dailyAt('09:00');
        $schedule->command('members:sweep-paused')->dailyAt('10:00');
        // Emails and alerts (config/notices.php): unread messages, new invitations, the week's overview.
        $schedule->command('messages:email-unread')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('invitations:announce')->everyTenMinutes()->withoutOverlapping();
        $schedule->command('invitations:weekly-email')->hourly()->withoutOverlapping();
        $schedule->call(fn () => \App\Domain\Ops\ErrorLog::prune())->dailyAt('04:00')->name('errors:prune');
        // What the privacy policy promises to forget.
        $schedule->call(fn () => \App\Domain\Membership\Retention::sweep())->dailyAt('04:10')->name('privacy:forget');
        // Free time that ends, and subscriptions read again in case an event got lost.
        $schedule->command('plans:sweep')->dailyAt('09:30')->withoutOverlapping();
        // A status can change with time alone: the lists sorted by it.
        $schedule->command('statuses:refresh')->dailyAt('02:30')->withoutOverlapping();
        // Follower crawler, every platform it can reach (also after signup and
        // profile saves: FollowerSync::afterResponse).
        $schedule->command('socials:refresh')->dailyAt('03:00')->withoutOverlapping();
        // Before the server's own backup (00:02), which takes the file along.
        $schedule->command('db:backup')->dailyAt('23:30')->withoutOverlapping();
        // The retired app's visits: only where its screens are still served.
        $legacy = fn (): bool => (bool) config('app.legacy_ui');
        $schedule->command('visits:send-reminders')->dailyAt('09:00')->when($legacy);
        $schedule->command('visits:flag-no-shows')->dailyAt('01:00')->when($legacy);
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');

        // Legacy Blade screens redirect into the React app (LEGACY_UI=true keeps them).
        $middleware->append(\App\Http\Middleware\RetireLegacyUi::class);

        // Same-origin web client: Sanctum cookie sessions. Native apps use bearer tokens.
        $middleware->statefulApi();
        // Reports of what broke must arrive whatever broke; they change nothing for anybody.
        $middleware->validateCsrfTokens(except: ['api/v1/errors']);

        $middleware->alias([
            'email.verified' => \App\Http\Middleware\EnsureEmailVerified::class,
            'profile.completed' => \App\Http\Middleware\EnsureProfileCompleted::class,
            'account.type' => \App\Http\Middleware\EnsureAccountType::class,
            'legacy.ui' => \App\Http\Middleware\EnsureLegacyUi::class,
            'approved' => \App\Http\Middleware\EnsureApprovedMember::class,
            'active' => \App\Http\Middleware\EnsureNotSuspended::class,
            'acting' => \App\Http\Middleware\ActForBrand::class,
        ]);

        // Runs on every request, not just /admin routes — it's the
        // thing that bounces an admin AWAY from the rest of the app too,
        // so it can't be scoped to an admin-only route group the way
        // email.verified/profile.completed are scoped to theirs.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureNotSuspended::class,
            \App\Http\Middleware\EnsureAdminConfinement::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Every fault is also collected in the admin, by kind, with one email for a new one.
        $exceptions->report(function (\Throwable $e): void {
            \App\Domain\Ops\ErrorLog::server($e);
        });

        // A refused action is an answer, not a fault: it goes to the client, not the log.
        $exceptions->dontReport([
            \App\Domain\Collaboration\CollaborationException::class,
            \App\Domain\Messaging\MessagingException::class,
            \App\Domain\Membership\MembershipException::class,
            \App\Domain\SupportDesk\SupportDeskException::class,
            \App\Domain\Team\TeamException::class,
            \App\Domain\Billing\PlanException::class,
        ]);

        // Rule violations from the Collaboration domain become stable, translatable API errors.
        $exceptions->render(function (\App\Domain\Collaboration\CollaborationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = match (true) {
                $e->reason === 'forbidden' => 403,
                $e->reason === 'too_many_attempts' => 429,
                $e->reason === 'pass_locked' => 423,
                in_array($e->reason, ['invalid_transition', 'slot_full', 'already_requested', 'slot_in_use', 'open_bookings', 'rating_closed', 'objection_closed', 'location_in_use', 'last_date', 'not_open_yet', 'too_many_pictures'], true) => 409,
                default => 422,
            };

            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage(), 'context' => (object) $e->context]], $status);
        });

        $exceptions->render(function (\App\Domain\Messaging\MessagingException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage(), 'context' => (object) []]], $e->status);
        });

        $exceptions->render(function (\App\Domain\Team\TeamException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage(), 'context' => (object) $e->context]], $e->status);
        });

        $exceptions->render(function (\App\Domain\Billing\PlanException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage(), 'context' => (object) $e->context]], $e->status);
        });

        // What is missing in the API, or not for this member, says so in words,
        // never the model's class name ("No query results for model [App\\Models\\User]").
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['error' => ['code' => 'not_found', 'message' => 'This is no longer available.', 'context' => (object) []]], 404);
        });

        // Plain form posts that hit a `throttle:` limiter (e.g. the OTP
        // sheet's Resend button) go back with the app's normal error toast
        // instead of a bare 429 page. fetch() callers still get JSON.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson() || $request->is('admin/*')) {
                return null;
            }

            return back()->with('app_error', 'Too many attempts — please wait a moment and try again.');
        });
    })->create();
