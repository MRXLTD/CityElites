<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OfferController extends Controller
{
    public function index(Request $request, Campaign $campaign): View
    {
        $this->authorizeCampaign($request, $campaign);

        $campaign->load('offers');

        return view('brand.campaigns.offers.index', [
            'campaign' => $campaign,
            'offers' => $campaign->offers,
        ]);
    }

    public function store(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $validated = $request->validate($this->timingRules($campaign, 'offer.', 5));

        $campaign->createOffersFromTiming($validated['offer']);

        session()->flash('app_success', 'Offer added!');

        return response()->json([
            'success' => true,
            'message' => 'Offer added!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }

    public function edit(Request $request, Campaign $campaign, Offer $offer): View
    {
        $this->authorizeCampaign($request, $campaign);

        abort_unless($offer->campaign_id === $campaign->id, 404);

        // A single-day window (start === end) means this offer was
        // created in "specific dates" mode; anything else (including
        // no dates at all) defaults to "range" mode for editing.
        $timingMode = 'range';
        $prefillStart = null;
        $prefillEnd = null;
        $prefillDates = [];

        if ($offer->visit_window_start && $offer->visit_window_end) {
            if ($offer->visit_window_start->equalTo($offer->visit_window_end)) {
                $timingMode = 'specific';
                $prefillDates = [$offer->visit_window_start->format('Y-m-d')];
            } else {
                $prefillStart = $offer->visit_window_start->format('Y-m-d');
                $prefillEnd = $offer->visit_window_end->format('Y-m-d');
            }
        }

        return view('brand.campaigns.offers.edit', [
            'campaign' => $campaign,
            'offer' => $offer,
            'timingMode' => $timingMode,
            'prefillStart' => $prefillStart,
            'prefillEnd' => $prefillEnd,
            'prefillDates' => $prefillDates,
        ]);
    }

    public function update(Request $request, Campaign $campaign, Offer $offer): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        abort_unless($offer->campaign_id === $campaign->id, 404);

        $validated = $request->validate($this->timingRules($campaign, '', 1));

        $specificDate = $validated['timing_mode'] === 'specific'
            ? ($validated['dates'][0] ?? null)
            : null;

        $offer->update([
            'slots' => $validated['slots'] ?? null,
            'guests_allowed' => $validated['guests_allowed'] ?? 0,
            'application_deadline' => $validated['application_deadline'] ?? null,
            'visit_window_start' => $specificDate ?? $validated['visit_window_start'] ?? null,
            'visit_window_end' => $specificDate ?? $validated['visit_window_end'] ?? null,
        ]);

        session()->flash('app_success', 'Offer updated!');

        return response()->json([
            'success' => true,
            'message' => 'Offer updated!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }

    private function authorizeCampaign(Request $request, Campaign $campaign): void
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);
        abort_unless($campaign->brand_profile_id === $user->brandProfile?->id, 403);
    }

    /**
     * Offers now only carry timing/capacity fields — name, description,
     * collaboration type, payment, and eligibility all live on the
     * Campaign (set once at campaign creation, not re-decided per
     * offer). $maxDates is 5 for store() — a single "specific dates"
     * submission can become up to 5 independent Offers, see
     * Campaign::createOffersFromTiming() — and 1 for update(), since
     * editing only ever touches the one existing Offer's own date.
     * Offer-level slots are only required when the campaign's own
     * capacity_mode is "offer" (chosen once, at campaign creation — not
     * re-decided here).
     */
    private function timingRules(Campaign $campaign, string $prefix, int $maxDates): array
    {
        $slotsRule = $campaign->capacity_mode === 'offer'
            ? ['required', 'integer', 'min:1']
            : ['nullable', 'integer', 'min:1'];

        return [
            $prefix.'slots' => $slotsRule,
            $prefix.'guests_allowed' => ['nullable', 'integer', 'min:0'],
            $prefix.'application_deadline' => ['nullable', 'date'],
            $prefix.'timing_mode' => ['required', 'in:range,specific'],
            $prefix.'visit_window_start' => ['nullable', 'date', 'required_if:'.$prefix.'timing_mode,range'],
            $prefix.'visit_window_end' => ['nullable', 'date', 'after_or_equal:'.$prefix.'visit_window_start', 'required_if:'.$prefix.'timing_mode,range'],
            $prefix.'dates' => ['nullable', 'array', 'min:1', 'max:'.$maxDates, 'required_if:'.$prefix.'timing_mode,specific'],
            $prefix.'dates.*' => ['date'],
        ];
    }
}
