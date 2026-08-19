<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin-side applications oversight — read-mostly across every brand's
 * applications, plus a support-driven status override and delete for
 * spam/cleanup. displayStatus()/dateLabel() mirror
 * BrandApplicationController's own derived-status logic (see that class's
 * docblock for what each state means) — re-implemented locally here since
 * it's small, read-only logic and this is the only other call site.
 */
class ApplicationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $validStatuses = ['all', 'pending', 'confirmed', 'completed', 'rejected'];
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $search = trim((string) $request->query('q', ''));

        $applications = Application::query()
            ->with(['influencerProfile.user', 'campaign.brandProfile', 'offer'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->whereHas('influencerProfile.user', fn ($q) => $q->where('name', 'ilike', $like))
                        ->orWhereHas('campaign', fn ($q) => $q->where('name', 'ilike', $like))
                        ->orWhereHas('campaign.brandProfile', fn ($q) => $q->where('business_name', 'ilike', $like));
                });
            })
            ->latest()
            ->get()
            ->map(function (Application $application) {
                $application->display_status = $this->displayStatus($application);

                return $application;
            });

        if ($status !== 'all') {
            $applications = $applications->where('display_status', $status);
        }

        $page = (int) $request->query('page', 1);
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $applications->forPage($page, self::PER_PAGE)->values(),
            $applications->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.applications.index', [
            'applications' => $paginated,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(Application $application): View
    {
        $application->load(['influencerProfile.user', 'campaign.brandProfile', 'offer', 'offerLocation']);

        return view('admin.applications.show', [
            'application' => $application,
            'displayStatus' => $this->displayStatus($application),
        ]);
    }

    public function updateStatus(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,accepted,rejected'],
        ]);

        $application->update(['status' => $validated['status']]);

        return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Application status updated.');
    }

    public function destroy(Application $application): RedirectResponse
    {
        $application->delete();

        return redirect()->route('admin.applications.index')->with('admin_success', 'Application deleted.');
    }

    private function displayStatus(Application $application): string
    {
        if ($application->status === 'rejected') {
            return 'rejected';
        }

        if ($application->status === 'accepted') {
            return $application->isCompleted() ? 'completed' : 'confirmed';
        }

        return 'pending';
    }
}
