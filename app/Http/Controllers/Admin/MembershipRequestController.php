<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Membership\MembershipException;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\MembershipService;
use App\Domain\Social\TakenHandles;
use App\Http\Controllers\Controller;
use App\Models\ContentNiche;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The review queue: who gets into the club. */
class MembershipRequestController extends Controller
{
    public function __construct(private readonly MembershipService $membership) {}

    public function index(Request $request): View
    {
        $status = $request->string('status', 'pending')->toString();
        $type = $request->string('type', 'all')->toString();
        $search = trim($request->string('q')->toString());

        $requests = MembershipRequest::query()
            ->when(in_array($status, ['pending', 'waitlisted', 'approved', 'declined'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($type, ['creator', 'brand'], true), fn ($q) => $q->where('type', $type))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%$search%")->orWhere('email', 'ilike', "%$search%")->orWhere('business_name', 'ilike', "%$search%")->orWhere('handle', 'ilike', "%$search%")))
            // The queue is first come, first served; decided ones newest first.
            ->when(in_array($status, ['pending', 'waitlisted'], true), fn ($q) => $q->orderBy('created_at'), fn ($q) => $q->orderByDesc('reviewed_at')->orderByDesc('id'))
            ->paginate(25)
            ->withQueryString();

        return view('admin.membership.index', [
            'requests' => $requests,
            'status' => $status,
            'type' => $type,
            'search' => $search,
            'counts' => MembershipRequest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(MembershipRequest $membershipRequest): View
    {
        return view('admin.membership.show', [
            'r' => $membershipRequest->load('reviewer'),
            'niches' => ContentNiche::query()->whereIn('id', $membershipRequest->details['niche_ids'] ?? [])->pluck('name'),
            'lookups' => $membershipRequest->lookups(),
            'taken' => collect($membershipRequest->details['socials'] ?? [])
                ->mapWithKeys(fn (array $s) => [(string) $s['platform'] => TakenHandles::accounts((string) $s['platform'], (string) $s['username'], $membershipRequest->user)])
                ->filter->isNotEmpty(),
            'declineReasons' => config('membership.decline_reasons'),
            'waitlistReasons' => config('membership.waitlist_reasons'),
        ]);
    }

    public function approve(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:2000']]);

        return $this->decide($request, fn () => $this->membership->approve($membershipRequest, $request->user(), $data['admin_note'] ?? null), 'Approved. The account is open and a welcome'.($membershipRequest->isCreator() ? ' with the card number' : '').' was emailed to '.$membershipRequest->email.'.');
    }

    public function waitlist(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $this->reason($request);

        return $this->decide($request, fn () => $this->membership->waitlist($membershipRequest, $request->user(), $data['reason'], $data['admin_note'] ?? null), 'Added to the waitlist and the applicant was told.');
    }

    public function decline(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $this->reason($request);

        return $this->decide($request, fn () => $this->membership->decline($membershipRequest, $request->user(), $data['reason'], $data['admin_note'] ?? null), 'Declined and the applicant was told.');
    }

    public function resend(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        return $this->decide($request, fn () => $this->membership->resend($membershipRequest), 'The welcome email was sent again.');
    }

    /** Count the applicant's handles now. */
    public function crawl(MembershipRequest $membershipRequest): RedirectResponse
    {
        UserController::countLater('request:'.$membershipRequest->id, $membershipRequest->details['socials'] ?? []);

        return back()->with('admin_success', UserController::COUNTING);
    }

    public function reopen(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        return $this->decide($request, fn () => $this->membership->reopen($membershipRequest, $request->user()), 'Back in the queue. Nobody was emailed.');
    }

    public function destroy(MembershipRequest $membershipRequest): RedirectResponse
    {
        $this->membership->delete($membershipRequest);

        return redirect()->route('admin.membership.index')->with('admin_success', 'Request deleted.');
    }

    /** The private note, on its own (a decision can carry it too). */
    public function note(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:2000']]);
        $membershipRequest->forceFill(['admin_note' => $data['admin_note'] ?? null])->save();

        return back()->with('admin_success', 'Note saved.');
    }

    /** A template, or the reviewer's own words when given. @return array{reason: string, admin_note?: string|null} */
    private function reason(Request $request): array
    {
        $data = $request->validate([
            'reason' => ['required_without:own_reason', 'nullable', 'string', 'max:255'],
            'own_reason' => ['nullable', 'string', 'min:10', 'max:255'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        return ['reason' => ($data['own_reason'] ?? null) ?: $data['reason'], 'admin_note' => $data['admin_note'] ?? null];
    }

    /** The audience-statistics screenshot, from private storage. */
    public function proof(MembershipRequest $membershipRequest): StreamedResponse
    {
        abort_unless($membershipRequest->proof_path && Storage::disk('local')->exists($membershipRequest->proof_path), 404);

        return Storage::disk('local')->response($membershipRequest->proof_path);
    }

    private function decide(Request $request, callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (MembershipException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', $success);
    }
}
