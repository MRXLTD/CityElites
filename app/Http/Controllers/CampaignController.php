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
            ->with('offers')
            ->latest()
            ->get();

        $niches = ContentNiche::orderBy('sort_order')->get();

        return view('brand.campaigns.index', [
            'campaigns' => $campaigns,
            'niches' => $niches,
            'stockImages' => self::STOCK_IMAGES,
        ]);
    }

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
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],

            'offer' => ['required', 'array'],
            'offer.name' => ['required', 'string', 'max:255'],
            'offer.description' => ['nullable', 'string', 'max:2000'],
            'offer.collaboration_type' => ['required', 'in:advertisement,review'],
            'offer.brand_brief' => ['nullable', 'string', 'max:2000'],
            'offer.payment_type' => ['required', 'in:cash,comped,both'],
            'offer.cash_amount' => ['nullable', 'numeric', 'min:0', 'required_if:offer.payment_type,cash,both'],
            'offer.comped_description' => ['nullable', 'string', 'max:1000', 'required_if:offer.payment_type,comped,both'],
            'offer.slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,offer'],
            'offer.guests_allowed' => ['nullable', 'integer', 'min:0'],
            'offer.min_followers' => ['nullable', 'integer', 'min:0'],
            'offer.allow_ineligible_to_apply' => ['boolean'],
            'offer.application_deadline' => ['nullable', 'date'],
            'offer.visit_window_start' => ['nullable', 'date'],
            'offer.visit_window_end' => ['nullable', 'date', 'after_or_equal:offer.visit_window_start'],
            'offer.niches' => ['required', 'array', 'min:1'],
            'offer.niches.*' => ['integer', 'exists:content_niches,id'],
            'offer.platforms' => ['required', 'array', 'min:1'],
            'offer.platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
        ]);

        $campaign = DB::transaction(function () use ($profile, $validated) {

            $campaign = $profile->campaigns()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'feature_image' => $validated['feature_image'] ?? null,
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
            ]);

            $offer = $campaign->offers()->create([
                'name' => $validated['offer']['name'],
                'description' => $validated['offer']['description'] ?? null,
                'collaboration_type' => $validated['offer']['collaboration_type'],
                'brand_brief' => $validated['offer']['brand_brief'] ?? null,
                'payment_type' => $validated['offer']['payment_type'],
                'cash_amount' => $validated['offer']['cash_amount'] ?? null,
                'comped_description' => $validated['offer']['comped_description'] ?? null,
                'slots' => $validated['offer']['slots'] ?? null,
                'guests_allowed' => $validated['offer']['guests_allowed'] ?? 0,
                'min_followers' => $validated['offer']['min_followers'] ?? null,
                'allow_ineligible_to_apply' => $validated['offer']['allow_ineligible_to_apply'] ?? false,
                'application_deadline' => $validated['offer']['application_deadline'] ?? null,
                'visit_window_start' => $validated['offer']['visit_window_start'] ?? null,
                'visit_window_end' => $validated['offer']['visit_window_end'] ?? null,
            ]);

            foreach ($validated['offer']['niches'] as $nicheId) {
                $offer->niches()->create([
                    'content_niche_id' => $nicheId,
                ]);
            }

            foreach ($validated['offer']['platforms'] as $platform) {
                $offer->platforms()->create([
                    'platform' => $platform,
                ]);
            }

            return $campaign;
        });

        session()->flash(
            'app_success',
            'Your campaign has been published!'
        );

        return response()->json([
            'success' => true,
            'message' => 'Your campaign has been published!',
            'redirect' => route('brand.campaigns.index'),
        ]);
    }
}
