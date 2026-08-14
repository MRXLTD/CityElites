<?php

namespace App\Http\Controllers;

use App\Models\ContentNiche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public const STOCK_IMAGES = [
        '0l.jpg', '1l.jpg', '2l.jpg', '3l.jpg', '4l.jpg',
        '5l.jpg', '6l.jpg', '8l.jpg', '9l.jpg', '10l.jpg',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        $campaigns = $profile->campaigns()
            ->latest()
            ->get();

        $niches = ContentNiche::orderBy('sort_order')->get();

        return view('brand.campaigns.index', [
            'campaigns' => $campaigns,
            'niches' => $niches,
            'stockImages' => self::STOCK_IMAGES,
        ]);
    }

    /**
     * Creates the Campaign only — collaboration type, payment, and
     * eligibility all live here now (not on a bundled first Offer, see
     * Campaign::createOffersFromTiming()'s docblock). Offers (bookable
     * date-slots) are added afterward from the campaign's own Offers
     * page, so this redirects there instead of the campaigns list.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'feature_image' => ['nullable', 'string', 'in:'.implode(',', self::STOCK_IMAGES)],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'collaboration_type' => ['required', 'in:advertisement,review'],
            'brand_brief' => ['nullable', 'string', 'max:2000'],
            'payment_type' => ['required', 'in:cash,comped,both'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'required_if:payment_type,cash,both'],
            'comped_description' => ['nullable', 'string', 'max:1000', 'required_if:payment_type,comped,both'],
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],
            'min_followers' => ['nullable', 'integer', 'min:0'],
            'allow_ineligible_to_apply' => ['boolean'],
            'niches' => ['required', 'array', 'min:1'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
        ]);

        $campaign = DB::transaction(function () use ($profile, $validated) {

            $campaign = $profile->campaigns()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'feature_image' => $validated['feature_image'] ?? null,
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => $validated['brand_brief'] ?? null,
                'payment_type' => $validated['payment_type'],
                'cash_amount' => $validated['cash_amount'] ?? null,
                'comped_description' => $validated['comped_description'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
                'min_followers' => $validated['min_followers'] ?? null,
                'allow_ineligible_to_apply' => $validated['allow_ineligible_to_apply'] ?? false,
            ]);

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
            }

            foreach ($validated['platforms'] as $platform) {
                $campaign->platforms()->create(['platform' => $platform]);
            }

            return $campaign;
        });

        session()->flash(
            'app_success',
            'Your campaign has been created! Now add an offer to make it bookable.'
        );

        return response()->json([
            'success' => true,
            'message' => 'Your campaign has been created!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }
}
