<?php

namespace App\Http\Controllers;

use App\Models\BrandLocation;
use App\Models\BrandProfile;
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
     * Distance is computed in PHP, in the map() step below, against
     * whichever of the brand's (now possibly several) locations is
     * NEAREST to the origin — computed per-campaign after the query
     * rather than in SQL, since a brand can have up to
     * BrandProfile::MAX_LOCATIONS rows now: a plain SQL join against
     * brand_locations would multiply out one Campaign row per location
     * (a real duplicate-results bug), and a correlated MIN() subquery
     * could get the distance number right but not which location it
     * came from — the card also needs to show that location's city.
     * brandProfile.locations is already eager-loaded above (at most 10
     * rows per brand), so doing the haversine math in PHP over that small
     * in-memory set is simpler and cheaper than either SQL alternative.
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
            ->with(['brandProfile.locations', 'brandProfile.user', 'niches', 'offers.platforms', 'offers.locations.brandLocation'])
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

        if ($sort === 'newest') {
            $query->orderByDesc('campaigns.created_at');
        } elseif ($sort === 'oldest') {
            $query->orderBy('campaigns.created_at');
        } elseif (! $hasOrigin) {
            // 'near' (the default) with nowhere to measure distance
            // from — the PHP-side distance sort below is a no-op (every
            // row's distance_km is null), so this is what actually
            // determines order in that case.
            $query->orderByDesc('is_featured')->latest();
        }

        $campaigns = $query->limit(self::FETCH_LIMIT)->get();

        $eligibilityInputs = $this->eligibilityService->inputsFor($user->influencerProfile);

        // reputationBadge() runs a couple of small queries of its own —
        // memoized per brand within this one request, since several
        // campaigns in the results commonly share the same brand and
        // would otherwise recompute an identical badge once per campaign.
        $badgesByBrand = [];
        $badgeFor = function (?BrandProfile $brandProfile) use (&$badgesByBrand) {
            if (! $brandProfile) {
                return null;
            }

            return $badgesByBrand[$brandProfile->id] ??= $brandProfile->reputationBadge();
        };

        $results = $campaigns
            ->map(function (Campaign $campaign) use ($eligibilityInputs, $today, $lat, $lng, $hasOrigin, $badgeFor) {
                $bookableOffers = $campaign->offers->filter(
                    fn ($offer) => $offer->visit_window_end && $offer->visit_window_end->toDateString() >= $today
                );

                // $offer->campaign is otherwise a fresh lazy-load per
                // offer (the reverse of an eager-loaded `offers`
                // relation isn't cached automatically) — both
                // eligibleLocations() ('all' mode) and
                // effectiveRemainingSlots() below read it, so this is
                // worth setting once here rather than once per call.
                $bookableOffers->each(fn ($offer) => $offer->setRelation('campaign', $campaign));

                // The set of locations THIS campaign can actually be
                // visited at — the union of its bookable offers' own
                // eligibleLocations() (each offer's own 'all'-vs-
                // 'specific' resolution, see Offer::eligibleLocations()),
                // not the brand's entire location list. A brand with
                // several locations but an offer pinned to just one of
                // them was previously measuring distance/showing the
                // city of a location that offer isn't even bookable at —
                // every campaign from the same brand ended up with the
                // same "nearest" distance regardless of which location
                // its own offers actually used, silently breaking the
                // "Near Me" sort for any multi-location brand.
                $locations = $bookableOffers
                    ->flatMap(fn ($offer) => $offer->eligibleLocations())
                    ->unique('id')
                    ->values();

                $nearest = $hasOrigin
                    ? $locations
                        ->map(fn (BrandLocation $location) => [
                            'location' => $location,
                            'distance_km' => $this->haversineKm($lat, $lng, (float) $location->latitude, (float) $location->longitude),
                        ])
                        ->sortBy('distance_km')
                        ->first()
                    : null;

                $location = $nearest['location'] ?? $locations->first();

                $eligibleOffersCount = $bookableOffers
                    ->filter(fn ($offer) => $this->eligibilityService->isEligible($campaign, $offer, $eligibilityInputs))
                    ->count();

                // Only meaningful when is_eligible is false (every bookable
                // offer ineligible) — tells the card whether to show
                // "Criteria not met — you can still apply" vs. a hard
                // "Criteria not met", per-offer allow_ineligible_to_apply
                // aggregated the same way eligibility itself is.
                $allowsIneligibleApply = $bookableOffers->contains(fn ($offer) => $offer->allow_ineligible_to_apply);

                // Card-level summary of Offer::effectiveRemainingSlots()
                // across every bookable offer — "full" here means every
                // single one of this campaign's offers is, not just one.
                // Informational only, same as campaign-detail-sheet's own
                // per-offer spots-left text — applying itself was never
                // slot-gated.
                $openOffersCount = $bookableOffers
                    ->filter(fn ($offer) => $offer->effectiveRemainingSlots() !== 0)
                    ->count();

                return [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'brand_username' => $campaign->brandProfile?->user?->username,
                    'business_name' => $campaign->brandProfile?->business_name,
                    'brand_reputation_badge' => $badgeFor($campaign->brandProfile),
                    'feature_image_url' => $campaign->featureImageUrl(),
                    'is_featured' => $campaign->is_featured,
                    'city' => $location?->city,
                    'lat' => $location?->latitude !== null ? (float) $location->latitude : null,
                    'lng' => $location?->longitude !== null ? (float) $location->longitude : null,
                    'distance_km' => isset($nearest['distance_km']) ? round($nearest['distance_km'], 1) : null,
                    'locations_count' => $locations->count(),
                    'offers_count' => $bookableOffers->count(),
                    'eligible_offers_count' => $eligibleOffersCount,
                    'is_eligible' => $eligibleOffersCount > 0,
                    'allows_ineligible_apply' => $allowsIneligibleApply,
                    'all_offers_full' => $openOffersCount === 0,
                ];
            })
            ->when($eligibility === 'eligible', fn ($results) => $results->where('is_eligible', true))
            ->when($eligibility === 'ineligible', fn ($results) => $results->where('is_eligible', false));

        if ($sort === 'near' && $hasOrigin) {
            $results = $results->sortBy([
                fn ($result) => [$result['distance_km'] === null, $result['distance_km']],
            ]);
        }

        return $results->take(self::RESULTS_LIMIT)->values()->all();
    }

    /**
     * Standard haversine formula — replaces the old SQL acos() version,
     * which multiplied out one Campaign row per brand_locations row once
     * a brand could have more than one (see searchCampaigns()'s own
     * docblock). min()/max() clamp the acos() input to [-1, 1] for the
     * same floating-point-rounding-past-1 reason the old SQL version's
     * least()/greatest() did.
     */
    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $radLat1 = deg2rad($lat1);
        $radLat2 = deg2rad($lat2);
        $radLngDelta = deg2rad($lng2 - $lng1);

        $cosValue = sin($radLat1) * sin($radLat2)
            + cos($radLat1) * cos($radLat2) * cos($radLngDelta);

        return 6371 * acos(max(-1, min(1, $cosValue)));
    }
}
