<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin-side applications oversight — read-mostly across every brand's
 * applications, plus a support-driven status override and delete for
 * spam/cleanup. displayStatus() mirrors BrandApplicationController's own
 * derived-status logic (see that class's docblock for what each state
 * means) — re-implemented locally here since it's small, read-only logic
 * and this is the only other call site.
 */
class ApplicationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $validStatuses = ['all', 'pending', 'accepted', 'proposed', 'scheduled', 'completed', 'rejected'];
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $search = trim((string) $request->query('q', ''));

        $applications = Application::query()
            ->with(['influencerProfile.user', 'campaign.brandProfile', 'offer', 'visit'])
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
        $application->load(['influencerProfile.user', 'campaign.brandProfile', 'offer', 'offerLocation', 'visit']);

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

    /**
     * A straight override path, not subject to the same rules the two
     * real parties are (see VisitController's own docblocks) — admin can
     * set the visit to any status directly (never through the QR/PIN
     * matching in VisitController::complete()), force any date, and
     * set/clear either side's rating regardless of the normal mutual-
     * reveal gate. Creates the Visit row on the fly if the application
     * had none yet (Visit::updateOrCreate), so admin can seed one from
     * scratch for support/testing purposes.
     */
    public function updateVisit(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'visit_status' => ['required', 'string', 'in:none,proposed,scheduled,completed,cancelled'],
            'scheduled_date' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'brand_rated_influencer' => ['nullable', 'in:1,0,'],
            'influencer_rated_brand' => ['nullable', 'in:1,0,'],
        ]);

        if ($validated['visit_status'] === 'none') {
            $application->visit()->delete();

            return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Visit removed.');
        }

        $toBool = fn (?string $value) => $value === '' || $value === null ? null : (bool) $value;

        $brandRated = $toBool($validated['brand_rated_influencer'] ?? null);
        $influencerRated = $toBool($validated['influencer_rated_brand'] ?? null);

        Visit::updateOrCreate(
            ['application_id' => $application->id],
            [
                'status' => $validated['visit_status'],
                'scheduled_date' => $validated['scheduled_date'] ?? null,
                'completed_at' => $validated['completed_at'] ?? null,
                'brand_rated_influencer' => $brandRated,
                'brand_rated_influencer_at' => $brandRated !== null ? now() : null,
                'influencer_rated_brand' => $influencerRated,
                'influencer_rated_brand_at' => $influencerRated !== null ? now() : null,
            ]
        );

        return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Visit updated.');
    }

    private function displayStatus(Application $application): string
    {
        if ($application->status === 'rejected') {
            return 'rejected';
        }

        if ($application->status === 'accepted') {
            return $application->visit?->status ?? 'accepted';
        }

        return 'pending';
    }
}
