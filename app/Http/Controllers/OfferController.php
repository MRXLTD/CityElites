<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OfferController extends Controller
{
    public function index(Request $request, Campaign $campaign): View
    {
        $this->authorizeCampaign($request, $campaign);

        $campaign->load(['offers.platforms', 'brandProfile.locations']);

        return view('brand.campaigns.offers.index', [
            'campaign' => $campaign,
            'offers' => $campaign->offers,
            'locations' => $campaign->brandProfile->locations,
        ]);
    }

    /**
     * A single submission can become several independent Offers (up to
     * 5 dates in "specific dates" timing mode — see
     * Campaign::createOffersFromData()), all sharing the same
     * collaboration type/payment/eligibility/cover image/platforms since
     * they came from one form.
     */
    public function store(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $validated = $request->validate($this->offerRules($campaign, 'offer.', 5));

        $this->authorizeLocationIds($campaign, $validated['offer']);

        $campaign->createOffersFromData($validated['offer']);

        session()->flash('app_success', 'Offer added!');

        return response()->json([
            'success' => true,
            'message' => 'Offer added!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }

    /**
     * Offer data for the edit action-sheet (components/offer-edit-
     * sheet.blade.php) to populate itself with — same "single shared
     * sheet, populated on demand via fetch" convention as
     * CampaignController::edit(), converted from a real page (the old
     * brand/campaigns/offers/edit.blade.php, deleted) to a sheet for the
     * same reason Edit Campaign was in the Ninth round: editing shouldn't
     * be a full navigation away from the offers list.
     */
    public function edit(Request $request, Campaign $campaign, Offer $offer): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        abort_unless($offer->campaign_id === $campaign->id, 404);

        $offer->load('platforms', 'locations');

        // A single-day window (start === end) means this offer was
        // created in "specific dates" mode; anything else (including
        // no dates at all) defaults to "range" mode for editing.
        $timingMode = 'range';
        $prefillStart = null;
        $prefillEnd = null;
        $prefillDate = null;

        if ($offer->visit_window_start && $offer->visit_window_end) {
            if ($offer->isSpecificDate()) {
                $timingMode = 'specific';
                $prefillDate = $offer->visit_window_start->format('Y-m-d');
            } else {
                $prefillStart = $offer->visit_window_start->format('Y-m-d');
                $prefillEnd = $offer->visit_window_end->format('Y-m-d');
            }
        }

        return response()->json([
            'id' => $offer->id,
            'name' => $offer->name,
            'collaboration_type' => $offer->collaboration_type,
            'brand_brief' => $offer->brand_brief,
            'feature_image' => $offer->feature_image,
            'feature_image_url' => $offer->featureImageUrl(),
            'payment_type' => $offer->payment_type,
            'cash_amount' => $offer->cash_amount !== null ? (int) $offer->cash_amount : null,
            'cash_description' => $offer->cash_description,
            'comped_description' => $offer->comped_description,
            'min_followers' => $offer->min_followers,
            'platforms' => $offer->platforms->pluck('platform')->values(),
            'location_mode' => $offer->location_mode,
            'location_ids' => $offer->locations->pluck('brand_location_id')->values(),
            'allow_ineligible_to_apply' => $offer->allow_ineligible_to_apply,
            'slots' => $offer->slots,
            'guests_allowed' => $offer->guests_allowed,
            'timing_mode' => $timingMode,
            'visit_window_start' => $prefillStart,
            'visit_window_end' => $prefillEnd,
            'date' => $prefillDate,
        ]);
    }

    public function update(Request $request, Campaign $campaign, Offer $offer): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        abort_unless($offer->campaign_id === $campaign->id, 404);

        $validated = $request->validate($this->offerRules($campaign, '', 1));

        $this->authorizeLocationIds($campaign, $validated);

        $specificDate = $validated['timing_mode'] === 'specific'
            ? ($validated['dates'][0] ?? null)
            : null;

        DB::transaction(function () use ($offer, $validated, $specificDate) {

            $offer->update([
                'name' => $validated['name'] ?? null,
                'location_mode' => $validated['location_mode'],
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => $validated['brand_brief'],
                'payment_type' => $validated['payment_type'],
                'cash_amount' => $validated['cash_amount'] ?? null,
                'cash_description' => $validated['cash_description'] ?? null,
                'comped_description' => $validated['comped_description'] ?? null,
                'min_followers' => $validated['min_followers'] ?? null,
                'allow_ineligible_to_apply' => $validated['allow_ineligible_to_apply'] ?? false,
                'feature_image' => $validated['feature_image'],
                'slots' => $validated['slots'] ?? null,
                'guests_allowed' => $validated['guests_allowed'] ?? 0,
                'visit_window_start' => $specificDate ?? $validated['visit_window_start'] ?? null,
                'visit_window_end' => $specificDate ?? $validated['visit_window_end'] ?? null,
            ]);

            $offer->platforms()->delete();

            foreach ($validated['platforms'] as $platform) {
                $offer->platforms()->create(['platform' => $platform]);
            }

            $offer->locations()->delete();

            if ($validated['location_mode'] === 'specific') {
                foreach ($validated['location_ids'] as $locationId) {
                    $offer->locations()->create(['brand_location_id' => $locationId]);
                }
            }
        });

        session()->flash('app_success', 'Offer updated!');

        return response()->json([
            'success' => true,
            'message' => 'Offer updated!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }

    /**
     * exists:brand_locations,id (in offerRules()) only proves each
     * submitted id is a REAL location row — not that it belongs to THIS
     * campaign's own brand. Never trust a client-supplied location id
     * without this cross-check, same reasoning as offer->campaign_id
     * ownership checks elsewhere in this controller.
     */
    private function authorizeLocationIds(Campaign $campaign, array $offerData): void
    {
        if (($offerData['location_mode'] ?? 'all') !== 'specific') {
            // 'all' resolves dynamically against the brand's current
            // locations (Offer::eligibleLocations()) — in practice a brand
            // can never actually reach 0 locations (both deletion paths,
            // BrandOnboardingController::destroyLocation() and
            // Admin\UserController::destroyBrandLocation(), already
            // enforce a floor of 1), but this offer would be silently
            // unbookable by anyone if that invariant were ever violated,
            // so check it directly rather than assume it forever holds.
            abort_if($campaign->brandProfile->locations()->count() === 0, 422, 'Add at least one business location before creating an offer.');

            return;
        }

        $ownLocationIds = $campaign->brandProfile->locations()->pluck('id');

        foreach ($offerData['location_ids'] ?? [] as $locationId) {
            abort_unless($ownLocationIds->contains($locationId), 422, 'Invalid location selected.');
        }
    }

    private function authorizeCampaign(Request $request, Campaign $campaign): void
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);
        abort_unless($campaign->brand_profile_id === $user->brandProfile?->id, 403);
    }

    /**
     * Everything an Offer needs — collaboration type, brand brief,
     * payment, eligibility (min_followers/platforms/
     * allow_ineligible_to_apply), a cover image, plus the timing/
     * capacity fields this already validated before the Twenty-second-
     * round rearchitecture moved the rest down from Campaign (see
     * CLAUDE.md). $maxDates is 5 for store() — a single "specific dates"
     * submission can become up to 5 independent Offers, see
     * Campaign::createOffersFromData() — and 1 for update(), since
     * editing only ever touches the one existing Offer's own date.
     * Offer-level slots are only required when the campaign's own
     * capacity_mode is "offer" (chosen once, at campaign creation — not
     * re-decided here). No separate application deadline — an offer's
     * own visit window is the implicit cutoff, per explicit user
     * decision (a distinct deadline field only confused the model).
     */
    private function offerRules(Campaign $campaign, string $prefix, int $maxDates): array
    {
        $slotsRule = $campaign->capacity_mode === 'offer'
            ? ['required', 'integer', 'min:1']
            : ['nullable', 'integer', 'min:1'];

        return [
            // Optional — falls back to the campaign name (Offer::
            // displayName()) when left blank. Surfaced on the offer-
            // centric Chats list and in chat event-card subtitles.
            $prefix.'name' => ['nullable', 'string', 'max:255'],
            $prefix.'collaboration_type' => ['required', 'in:advertisement,review,attendance'],
            $prefix.'brand_brief' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            $prefix.'payment_type' => ['required', 'in:cash,comped,both'],
            $prefix.'cash_amount' => ['nullable', 'integer', 'min:0', 'required_if:'.$prefix.'payment_type,cash,both'],
            $prefix.'cash_description' => ['nullable', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length'), 'required_if:'.$prefix.'payment_type,cash,both'],
            $prefix.'comped_description' => ['nullable', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length'), 'required_if:'.$prefix.'payment_type,comped'],
            // Floor is app-wide and admin-configurable (config('app.
            // min_followers_threshold'), see /admin/settings) rather than
            // hardcoded — an offer can require more than the floor, never
            // less. Required, not nullable: this marketplace doesn't
            // offer a "no minimum" option, by explicit product decision.
            $prefix.'min_followers' => ['required', 'integer', 'min:'.config('app.min_followers_threshold')],
            // 'all' resolves dynamically against the brand's current
            // location list (see Offer::eligibleLocations()) — 'specific'
            // pins it to exactly the submitted location_ids. Ownership
            // (every id actually belongs to THIS brand) is checked
            // separately in authorizeLocationIds() — exists:brand_locations,id
            // alone only proves the id is a real row, not that it's this
            // brand's own.
            $prefix.'location_mode' => ['required', 'in:all,specific'],
            $prefix.'location_ids' => ['exclude_if:'.$prefix.'location_mode,all', 'required_if:'.$prefix.'location_mode,specific', 'array', 'min:1'],
            $prefix.'location_ids.*' => ['integer', 'exists:brand_locations,id'],
            $prefix.'allow_ineligible_to_apply' => ['boolean'],
            // Must be exactly the path shape CampaignController::
            // uploadCoverImage() itself generates — that endpoint is
            // shared between campaign and offer cover uploads (it takes
            // no Campaign/Offer parameter, it's a stateless crop/upload
            // utility), so the same regex applies here too.
            $prefix.'feature_image' => ['required', 'string', 'regex:/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/'],
            $prefix.'platforms' => ['required', 'array', 'min:1'],
            $prefix.'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
            $prefix.'slots' => $slotsRule,
            $prefix.'guests_allowed' => ['nullable', 'integer', 'min:0'],
            $prefix.'timing_mode' => ['required', 'in:range,specific'],
            $prefix.'visit_window_start' => ['nullable', 'date', 'required_if:'.$prefix.'timing_mode,range'],
            $prefix.'visit_window_end' => ['nullable', 'date', 'after_or_equal:'.$prefix.'visit_window_start', 'required_if:'.$prefix.'timing_mode,range'],
            // exclude_if is what actually makes this either/or: 'range'
            // mode's own payload sends dates as [] (an empty array, not
            // null — see offer-timing-fields.blade.php's
            // readOfferTimingPayload()), and `nullable` only bypasses
            // validation for an actual null, not an empty array. Without
            // exclude_if, the unconditional min:1 below still ran against
            // that empty array in range mode and failed every time,
            // regardless of required_if never having required it.
            // MUST be the first rule in this array — Laravel evaluates a
            // field's rules in order, and exclude_if only takes effect
            // for rules still to come; listed after min:1 it's already
            // too late; that rule has already failed by the time
            // exclude_if would have excluded the field.
            $prefix.'dates' => ['exclude_if:'.$prefix.'timing_mode,range', 'nullable', 'array', 'min:1', 'max:'.$maxDates, 'required_if:'.$prefix.'timing_mode,specific'],
            $prefix.'dates.*' => ['date'],
        ];
    }
}
