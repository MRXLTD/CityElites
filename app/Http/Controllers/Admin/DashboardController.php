<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Ops\DatabaseBackup;
use App\Domain\Ops\JobRuns;
use App\Domain\Social\CrawlerState;
use App\Domain\SupportDesk\AdminInbox;
use App\Domain\Trust\Reports;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\View\View;

/** /admin's landing page: what waits for an admin, then real platform-wide counts. */
class DashboardController extends Controller
{
    public function index(DatabaseBackup $backup): View
    {
        $by = Collaboration::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $n = fn (Status ...$s) => (int) collect($s)->sum(fn (Status $x) => $by[$x->value] ?? 0);
        $members = fn () => User::query()->where('account_type', '!=', 'admin');

        // Deliveries close to "silence approves", so a brand that forgot can be reminded.
        $silentFrom = now()->subDays(max(0, (int) config('collaboration.auto_release_days') - 2));
        // An advertisement alone waits for the brand's word; a review completes by itself.
        $forgotten = Collaboration::query()->with('offer')->where('status', Status::Delivered->value)->where('delivered_at', '<=', $silentFrom)->get()->filter(fn (Collaboration $c) => $c->requiresContentApproval())->count();

        return view('admin.dashboard.index', [
            'attention' => array_values(array_filter([
                ['n' => $backup->isStale() ? 1 : 0, 'one' => 'database backup that did not run last night', 'many' => '', 'url' => route('admin.health.index'), 'icon' => 'database-exclamation'],
                ['n' => count(array_filter(JobRuns::all(), fn (array $job) => $job['problem'] !== null || $job['late'])), 'one' => 'job of the server that did not run as it should', 'many' => 'jobs of the server that did not run as they should', 'url' => route('admin.health.index'), 'icon' => 'heart-broken'],
                ['n' => auth()->user()->hasTwoFactor() ? 0 : 1, 'one' => 'account without two-factor sign-in: yours', 'many' => '', 'url' => route('admin.security.index'), 'icon' => 'shield-lock'],
                ['n' => MembershipRequest::query()->where('status', 'pending')->count(), 'one' => 'request to join', 'many' => 'requests to join', 'url' => route('admin.membership.index'), 'icon' => 'user-check'],
                ['n' => Reports::openCount(), 'one' => 'report', 'many' => 'reports', 'url' => route('admin.reports.index'), 'icon' => 'flag'],
                ['n' => AdminInbox::waiting(), 'one' => 'message waiting for an answer', 'many' => 'messages waiting for an answer', 'url' => route('admin.inbox.index'), 'icon' => 'inbox'],
                ['n' => $members()->where('account_status', 1)->whereNull('suspended_at')->count(), 'one' => 'member not approved', 'many' => 'members not approved', 'url' => route('admin.users.index', ['state' => 'unapproved']), 'icon' => 'users'],
                ['n' => $n(Status::Disputed), 'one' => 'booking in review', 'many' => 'bookings in review', 'url' => route('admin.collaborations.index', ['status' => 'disputed']), 'icon' => 'alert-circle'],
                ['n' => $forgotten, 'one' => 'delivery about to complete without an answer', 'many' => 'deliveries about to complete without an answer', 'url' => route('admin.collaborations.index', ['status' => 'delivered']), 'icon' => 'clock'],
                ['n' => MembershipRequest::query()->where('status', 'approved')->whereNull('accepted_at')->where('invite_expires_at', '<', now())->count(), 'one' => 'approval whose link expired unused', 'many' => 'approvals whose links expired unused', 'url' => route('admin.membership.index', ['status' => 'approved']), 'icon' => 'link-off'],
            ], fn ($row) => $row['n'] > 0)),
            'brandCount' => User::where('account_type', 'brand')->count(),
            'influencerCount' => User::where('account_type', 'influencer')->count(),
            'adminCount' => User::where('account_type', 'admin')->count(),
            'suspendedCount' => User::whereNotNull('suspended_at')->count(),
            'invitationCounts' => OfferController::counts(),
            'bookingCounts' => [
                'requests' => $n(Status::Requested, Status::Waitlisted),
                'today' => Collaboration::query()->where('status', Status::Confirmed->value)->visitOn()->count(),
                'upcoming' => $n(Status::Confirmed),
                'delivery' => $n(Status::CheckedIn, Status::Delivered),
                'completed' => $n(Status::Completed),
                'ended' => $n(Status::Cancelled, Status::Declined, Status::Expired, Status::NotDelivered, Status::NoShow),
            ],
            'income' => AdminRoles::allows(auth()->user(), 'admin.plans.index') ? PlanController::income() : null,
            'crawler' => CrawlerState::all(),
            'recentUsers' => User::with(['brandProfile', 'influencerProfile'])->latest()->limit(10)->get(),
        ]);
    }
}
