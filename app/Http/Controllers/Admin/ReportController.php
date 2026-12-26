<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Removal;
use App\Domain\Messaging\CollabMessage;
use App\Domain\Trust\Report;
use App\Domain\Trust\ReportException;
use App\Domain\Trust\Reports;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Reports about members, invitations and conversations: a person looks at each and decides. */
class ReportController extends Controller
{
    public function __construct(private readonly Reports $reports) {}

    public function index(Request $request): View
    {
        $open = $request->string('state', 'open')->toString() !== 'decided';
        $search = trim($request->string('q')->toString());

        return view('admin.reports.index', [
            'reports' => Report::query()->with('reported', 'reporter')
                ->when($open, fn ($q) => $q->where('status', 'open')->orderBy('id'), fn ($q) => $q->where('status', '!=', 'open')->orderByDesc('decided_at'))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('about', 'ilike', "%$search%")->orWhere('details', 'ilike', "%$search%")
                    ->orWhere('reporter_name', 'ilike', "%$search%")->orWhere('reporter_email', 'ilike', "%$search%")
                    ->orWhereHas('reported', fn ($u) => $u->where('name', 'ilike', "%$search%")->orWhere('username', 'ilike', "%$search%"))))
                ->paginate(25)->withQueryString(),
            'open' => $open,
            'search' => $search,
            'openCount' => Reports::openCount(),
        ]);
    }

    public function show(Report $report): View
    {
        $report->load('reported.influencerProfile', 'reported.brandProfile', 'reporter', 'offer', 'collaboration', 'decider');

        return view('admin.reports.show', [
            'r' => $report,
            'messages' => $report->collaboration_id ? CollabMessage::query()->where('collaboration_id', $report->collaboration_id)->with('sender')->orderByDesc('id')->limit(200)->get()->reverse()->values() : collect(),
            'others' => Report::query()->whereKeyNot($report->id)->where('reported_user_id', $report->reported_user_id ?? 0)->latest('id')->limit(10)->get(),
            'live' => $report->reported ? Removal::liveCount($report->reported) : 0,
        ]);
    }

    public function dismiss(Request $request, Report $report): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null;

        return $this->decide(fn () => $this->reports->dismiss($report, $request->user(), $note), 'Dismissed. Whoever reported it was told.');
    }

    public function warn(Request $request, Report $report): RedirectResponse
    {
        return $this->decide(fn () => $this->reports->warn($report, $request->user(), $this->reason($request)), 'The member was warned by email.');
    }

    public function remove(Request $request, Report $report): RedirectResponse
    {
        $what = $report->subject === 'profile'
            ? $request->validate(['what' => ['required', 'array'], 'what.*' => ['in:photos,texts']], ['what.required' => 'Tick what to remove.'])['what']
            : [];

        return $this->decide(fn () => $this->reports->remove($report, $request->user(), $this->reason($request), $what), 'Removed. The member was told why.');
    }

    public function suspend(Request $request, Report $report): RedirectResponse
    {
        return $this->decide(fn () => $this->reports->suspend($report, $request->user(), $this->reason($request), $request->boolean('cancel_bookings')), 'The member is suspended and was told why.');
    }

    /** Goes to the member as it is written. */
    private function reason(Request $request): string
    {
        return $request->validate(['note' => ['required', 'string', 'min:10', 'max:2000']], ['note.required' => 'Write why: the member gets it by email.', 'note.min' => 'Write a little more: the member gets it by email.'])['note'];
    }

    private function decide(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (ReportException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', $success);
    }
}
