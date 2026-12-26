<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ops\DatabaseBackup;
use App\Domain\Ops\EmailCount;
use App\Domain\Ops\ErrorReport;
use App\Domain\Ops\JobRuns;
use App\Domain\Social\CrawlerState;
use App\Http\Controllers\Controller;
use App\Mail\AdminNoticeMail;
use App\Services\ApnsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Admin → Health: whether what runs by itself does (user decision 2026-12-25). */
class HealthController extends Controller
{
    public function index(DatabaseBackup $backup): View
    {
        $jobs = JobRuns::all();
        $free = (float) @disk_free_space(storage_path());
        $total = (float) @disk_total_space(storage_path());

        return view('admin.health.index', [
            'jobs' => $jobs,
            'backup' => $backup->latest(),
            'emails' => ['today' => EmailCount::last(1), 'week' => EmailCount::last(7)],
            'crawler' => CrawlerState::all(),
            // One line each: fine or not, and why.
            'checks' => [
                ['label' => 'Server jobs', 'fine' => ! array_filter($jobs, fn (array $j) => $j['late'] || $j['problem'] !== null), 'text' => ($bad = count(array_filter($jobs, fn (array $j) => $j['late'] || $j['problem'] !== null))) === 0 ? 'All ran when they should' : "{$bad} of ".count($jobs).' did not run as they should'],
                ['label' => 'Backup', 'fine' => ! $backup->isStale(), 'text' => $backup->isStale() ? 'None from last night' : 'Last night’s is there'],
                ['label' => 'Emails', 'fine' => EmailCount::last(1)['failed'] === 0, 'text' => EmailCount::last(1)['failed'] === 0 ? 'None refused today' : EmailCount::last(1)['failed'].' refused today'],
                ['label' => 'Errors', 'fine' => ($open = ErrorReport::query()->whereNull('resolved_at')->count()) === 0, 'text' => $open === 0 ? 'None open' : "{$open} open", 'url' => route('admin.errors.index')],
                ['label' => 'Room on the disk', 'fine' => $total <= 0 || $free / $total > 0.1, 'text' => $total > 0 ? round($free / 1024 ** 3).' of '.round($total / 1024 ** 3).' GB free' : 'Unknown'],
            ],
            'facts' => [
                'Version' => trim((string) @file_get_contents(base_path('VERSION'))),
                'PHP' => PHP_VERSION,
                'Database' => 'PostgreSQL '.DB::scalar('SHOW server_version').', '.number_format(((int) DB::scalar('SELECT pg_database_size(current_database())')) / 1024 ** 2, 0).' MB',
                'Push to iPhones' => app(ApnsService::class)->isConfigured() ? 'On' : 'Waits for Apple’s key',
            ],
        ]);
    }

    /** An email to whoever asks: does anything arrive at all? */
    public function email(Request $request): RedirectResponse
    {
        $me = $request->user();
        try {
            Mail::to($me->email)->send(new AdminNoticeMail('errors', 'A test of our emails', ['It arrived, so emails go out.'], [], route('admin.health.index'), 'Open Health'));
        } catch (\Throwable $e) {
            report($e);
            EmailCount::failed();

            return back()->with('admin_error', 'The mail server said no: '.Str::limit($e->getMessage(), 200));
        }

        return back()->with('admin_success', "Sent to {$me->email}.");
    }
}
