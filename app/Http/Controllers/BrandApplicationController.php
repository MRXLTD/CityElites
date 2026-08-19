<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Brand-side application review — the "Applications" bottom-nav tab.
 * Symmetric to ApplicationController, which handles the influencer's own
 * side of applying/viewing applications; this one is the brand's side of
 * seeing who applied and accepting/rejecting them, kept in its own
 * controller rather than added to ApplicationController since the two
 * are quite different concerns even though they touch the same table
 * (mirrors how CampaignController/OfferController are brand-only while
 * ApplicationController stayed influencer-only).
 */
class BrandApplicationController extends Controller
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibilityService
    ) {}

    /**
     * Every application across every one of this brand's campaigns, in
     * one flat list — theme-source/page-tasks-dash.html's "Assigned to
     * You" card pattern, one row per application. display_status is
     * DERIVED at read time, same "Expired" precedent already established
     * on the influencer's own Offers page (ApplicationController::
     * index()): 'accepted' splits into "confirmed" (visit still ahead)
     * vs. "completed" (visit date already passed) without ever writing
     * either back to the database — there's no QR-scan completion flow
     * built yet (see CLAUDE.md's "Not started yet"), so "completed" here
     * is a best-effort inference from the date, not a real scan
     * confirmation.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $brandProfile = $user->brandProfile;

        abort_unless($brandProfile, 404);

        $applications = Application::query()
            ->whereHas('campaign', fn ($query) => $query->where('brand_profile_id', $brandProfile->id))
            ->with(['influencerProfile.user', 'campaign', 'offer'])
            ->latest()
            ->get()
            ->map(function (Application $application) {
                $application->display_status = $this->displayStatus($application);

                return $application;
            });

        return view('brand.applications.index', [
            'applications' => $applications,
        ]);
    }

    /**
     * Applicant summary for the shared application-detail-sheet.blade.php
     * — fetched on demand when a brand taps an application row, same
     * "single shared sheet, populated via fetch" convention as every
     * other detail sheet in this app. Reuses CampaignEligibilityService::
     * inputsFor() for niches/reach rather than re-deriving them, since
     * that's the exact same aggregate (max follower count across the
     * influencer's own social rows) already computed there.
     */
    public function show(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $application->load(['influencerProfile.user', 'influencerProfile.locations.location', 'campaign', 'offer']);

        $profile = $application->influencerProfile;
        $inputs = $this->eligibilityService->inputsFor($profile);

        $niches = $profile->niches()
            ->with('contentNiche')
            ->get()
            ->pluck('contentNiche.name')
            ->filter()
            ->values();

        $cities = $profile->locations
            ->pluck('location.name')
            ->filter()
            ->values();

        return response()->json([
            'id' => $application->id,
            'status' => $application->status,
            'display_status' => $this->displayStatus($application),
            'influencer_name' => $profile->user->name,
            'cities' => $cities,
            'niches' => $niches,
            'reach' => $inputs['followers'],
            'message' => $application->message,
            'campaign_name' => $application->campaign->name,
            'date_label' => $this->dateLabel($application->offer),
        ]);
    }

    /**
     * Accept/decline — a single status field update, always available
     * regardless of the application's current status (lets a brand
     * change their mind either direction), matching this app's existing
     * "one shared PATCH, simple validation" convention (e.g.
     * OfferController::update()) rather than separate accept()/decline()
     * endpoints for what's really the same one-field write.
     */
    public function updateStatus(Request $request, Application $application): JsonResponse
    {
        $this->authorizeApplication($request, $application);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:accepted,rejected'],
        ]);

        $application->update(['status' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'accepted' ? 'Application accepted.' : 'Application declined.',
        ]);
    }

    private function authorizeApplication(Request $request, Application $application): void
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $application->loadMissing('campaign');

        abort_unless($application->campaign->brand_profile_id === $user->brandProfile?->id, 403);
    }

    private function displayStatus(Application $application): string
    {
        if ($application->status === 'rejected') {
            return 'rejected';
        }

        if ($application->status === 'accepted') {
            return ($application->offer?->visit_window_end && $application->offer->visit_window_end->isPast())
                ? 'completed'
                : 'confirmed';
        }

        return 'pending';
    }

    private function dateLabel(?Offer $offer): string
    {
        if (!$offer || !$offer->visit_window_start || !$offer->visit_window_end) {
            return '—';
        }

        if ($offer->visit_window_start->equalTo($offer->visit_window_end)) {
            return $offer->visit_window_start->format('M j, Y');
        }

        return $offer->visit_window_start->format('M j').' – '.$offer->visit_window_end->format('M j, Y');
    }
}
