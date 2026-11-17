<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Membership\MembershipException;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\MembershipService;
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
            ->orderBy('created_at')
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
            'declineReasons' => config('membership.decline_reasons'),
            'waitlistReasons' => config('membership.waitlist_reasons'),
        ]);
    }

    public function approve(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        return $this->decide($request, fn () => $this->membership->approve($membershipRequest, $request->user(), $request->input('admin_note')), 'Approved. An invitation was emailed to '.$membershipRequest->email.'.');
    }

    public function waitlist(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'admin_note' => ['nullable', 'string', 'max:2000']]);

        return $this->decide($request, fn () => $this->membership->waitlist($membershipRequest, $request->user(), $data['reason'], $data['admin_note'] ?? null), 'Added to the waitlist and the applicant was told.');
    }

    public function decline(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'admin_note' => ['nullable', 'string', 'max:2000']]);

        return $this->decide($request, fn () => $this->membership->decline($membershipRequest, $request->user(), $data['reason'], $data['admin_note'] ?? null), 'Declined and the applicant was told.');
    }

    public function resend(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        return $this->decide($request, fn () => $this->membership->resend($membershipRequest), 'A fresh invitation was emailed. The old link no longer works.');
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
