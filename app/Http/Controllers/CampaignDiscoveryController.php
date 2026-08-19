<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\ContentNiche;
use App\Models\User;
use App\Services\CampaignEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CampaignDiscoveryController extends Controller
{
    public function __construct(
        private readonly CampaignEligibilityService $eligibilityService
    ) {}

    /**
     * Plenty for a first pass — no pagination yet, matching how small the
     * live campaign catalog actually is at this stage of the product.
     */
    private const RESULTS_LIMIT = 50;

    /**
     * Eligibility filtering happens in PHP, after the DB query (see
     * CampaignEligibilityService) — fetch a wider pre-filter set than
     * RESULTS_LIMIT so filtering down to "Eligible only" still returns a
     * full 50 when that many eligible campaigns actually exist, without
     * pulling the entire catalog into PHP on every request.
     */
    private const FETCH_LIMIT = 300;

    /**
     * Server-rendered first paint: computed using the influencer's own
     * primary saved city (InfluencerLocation, sort_order asc — the first
     * one they picked in onboarding) as the distance origin, since we
     * don't have the device's real coordinates yet on a plain page load —
     * that only arrives afterward via a JS geolocation prompt, which then
     * re-fetches through search() below with real coordinates. Results are
     * embedded as JSON and rendered client-side (see influencer/discover.
     * blade.php) rather than twice in both Blade and JS, so there's a
     * single source of truth for the list-item markup. Defaults match the
     * page's own JS default control state: sort by distance, eligible
     * campaigns only.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $primaryCity = $user->influencerProfile
            ?->locations()
            ->with('location')
            ->orderBy('sort_order')
            ->first()
            ?->location;

        $results = $this->searchCampaigns(
            $user,
            $primaryCity?->latitude !== null ? (float) $primaryCity->latitude : null,
            $primaryCity?->longitude !== null ? (float) $primaryCity->longitude : null,
            null,
            'near',
            'eligible',
            null
        );

        return view('influencer.discover', [
            'results' => $results,
            'fallbackCityName' => $primaryCity?->name,
            'originLat' => $primaryCity?->latitude !== null ? (float) $primaryCity->latitude : null,
            'originLng' => $primaryCity?->longitude !== null ? (float) $primaryCity->longitude : null,
            'niches' => ContentNiche::orderBy('sort_order')->get(),
        ]);
    }

    /**
     * AJAX re-query, driven by the search box (debounced, as-you-type —
     * same convention as this app's other live-search inputs), by the
     * geolocation prompt resolving with real device coordinates, and by
     * the Sort By / Show / Content Niche controls. Falls back to the same
     * primary-city origin as index() when no lat/lng is supplied, so a
     * plain search-box query still returns distance-sorted results even
     * before/without geolocation.
     */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'sort' => ['nullable', 'in:near,newest,oldest'],
            'eligibility' => ['nullable', 'in:eligible,ineligible,all'],
            'niche' => ['nullable', 'integer', 'exists:content_niches,id'],
        ]);

        $lat = $validated['lat'] ?? null;
        $lng = $validated['lng'] ?? null;

        if ($lat === null || $lng === null) {
            $primaryCity = $user->influencerProfile
                ?->locations()
                ->with('location')
                ->orderBy('sort_order')
                ->first()
                ?->location;

            $lat = $lat ?? ($primaryCity?->latitude !== null ? (float) $primaryCity->latitude : null);
            $lng = $lng ?? ($primaryCity?->longitude !== null ? (float) $primaryCity->longitude : null);
        }

        $results = $this->searchCampaigns(
            $user,
            $lat,
            $lng,
            $validated['q'] ?? null,
            $validated['sort'] ?? 'near',
            $validated['eligibility'] ?? 'eligible',
            $validated['niche'] ?? null
        );

        return response()->json(['results' => $results]);
    }

    /**
     * A campaign stays discoverable as long as at least one of its
     * offers hasn't reached its last bookable day yet — a campaign whose
     * every offer has already passed has nothing left an influencer
     * could act on, same reasoning as why the brand-side offers-index
     * page treats "no offers" as its own empty state, just extended to
     * "no offers still in the future" now that dates live per-offer and
     * a campaign can have several.
     *
     * Eligibility (niches from the campaign, min_followers/platforms
     * from each offer — see CampaignEligibilityService) is computed
     * per-offer and then AGGREGATED to the campaign card: `is_eligible`
     * is true if the influencer is eligible for at least one of the
     * campaign's still-bookable offers, and `eligible_offers_count` /
     * `offers_count` are shown on the card so the influencer can see at
     * a glance how many of a campaign's offers they actually qualify
     * for. This is deliberately computed in PHP rather than SQL — see
     * the class-level docblock on CampaignEligibilityService.
     *
     * Distance is computed in SQL via the standard haversine formula
     * against brand_locations whenever an origin is known — regardless of
     * the chosen sort, since the UI shows "X km away" on every card, not
     * just in "Near Me" sort (single location per brand today, see
     * CLAUDE.md's "Brand onboarding" — a future multi-location tier would
     * need this narrowed to one row per brand_profile_id to avoid
     * duplicate campaign rows from the join, but that doesn't exist yet).
     * least()/greatest() clamp acos()'s input to [-1, 1] since floating-
     * point rounding can otherwise push it fractionally past 1 for a
     * point at (or extremely near) the origin itself, which would
     * otherwise make acos() return NaN.
     *
     * $nicheId (the Content Niche dropdown filter) is a single-select,
     * checked against the campaign (niches stayed campaign-level) — a
     * campaign matches if it has that ONE niche among its own.
     */
    private function searchCampaigns(
        User $user,
        ?float $lat,
        ?float $lng,
        ?string $search,
        string $sort,
        string $eligibility,
        ?int $nicheId
    ): array {
        $today = now()->toDateString();

        $query = Campaign::query()
            ->where('status', 'active')
            ->whereHas('offers', function ($inner) use ($today) {
                $inner->whereDate('visit_window_end', '>=', $today);
            })
            ->with(['brandProfile.locations', 'brandProfile.user', 'niches', 'offers.platforms'])
            ->select('campaigns.*');

        if ($nicheId) {
            $query->whereHas('niches', function ($inner) use ($nicheId) {
                $inner->where('content_niche_id', $nicheId);
            });
        }

        if ($search) {
            $like = '%'.$search.'%';

            $query->where(function ($outer) use ($like) {
                $outer->where('campaigns.name', 'ilike', $like)
                    ->orWhereHas('brandProfile', function ($inner) use ($like) {
                        $inner->where('business_name', 'ilike', $like);
                    })
                    ->orWhereHas('brandProfile.locations', function ($inner) use ($like) {
                        $inner->where('city', 'ilike', $like)
                            ->orWhere('formatted_address', 'ilike', $like);
                    });
            });
        }

        $hasOrigin = $lat !== null && $lng !== null;

        if ($hasOrigin) {
            $query->leftJoin('brand_profiles', 'brand_profiles.id', '=', 'campaigns.brand_profile_id')
                ->leftJoin('brand_locations', 'brand_locations.brand_profile_id', '=', 'brand_profiles.id')
                ->selectRaw(
                    '6371 * acos(least(1, greatest(-1,
                        cos(radians(?)) * cos(radians(brand_locations.latitude)) * cos(radians(brand_locations.longitude) - radians(?))
                        + sin(radians(?)) * sin(radians(brand_locations.latitude))
                    ))) as distance_km',
                    [$lat, $lng, $lat]
                );
        }

        if ($sort === 'newest') {
            $query->orderByDesc('campaigns.created_at');
        } elseif ($sort === 'oldest') {
            $query->orderBy('campaigns.created_at');
        } elseif ($hasOrigin) {
            // 'near' (the default) — falls back below when there's
            // nowhere to measure distance from at all.
            $query->orderByRaw('distance_km asc nulls last');
        } else {
            $query->orderByDesc('is_featured')->latest();
        }

        $campaigns = $query->limit(self::FETCH_LIMIT)->get();

        $eligibilityInputs = $this->eligibilityService->inputsFor($user->influencerProfile);

        return $campaigns
            ->map(function (Campaign $campaign) use ($eligibilityInputs, $today) {
                $location = $campaign->brandProfile?->locations->first();

                $bookableOffers = $campaign->offers->filter(
                    fn ($offer) => $offer->visit_window_end && $offer->visit_window_end->toDateString() >= $today
                );

                $eligibleOffersCount = $bookableOffers
                    ->filter(fn ($offer) => $this->eligibilityService->isEligible($campaign, $offer, $eligibilityInputs))
                    ->count();

                return [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'brand_username' => $campaign->brandProfile?->user?->username,
                    'business_name' => $campaign->brandProfile?->business_name,
                    'feature_image_url' => $campaign->featureImageUrl(),
                    'is_featured' => $campaign->is_featured,
                    'city' => $location?->city,
                    'lat' => $location?->latitude !== null ? (float) $location->latitude : null,
                    'lng' => $location?->longitude !== null ? (float) $location->longitude : null,
                    'distance_km' => $campaign->distance_km !== null ? round((float) $campaign->distance_km, 1) : null,
                    'offers_count' => $bookableOffers->count(),
                    'eligible_offers_count' => $eligibleOffersCount,
                    'is_eligible' => $eligibleOffersCount > 0,
                ];
            })
            ->when($eligibility === 'eligible', fn ($results) => $results->where('is_eligible', true))
            ->when($eligibility === 'ineligible', fn ($results) => $results->where('is_eligible', false))
            ->take(self::RESULTS_LIMIT)
            ->values()
            ->all();
    }
}
