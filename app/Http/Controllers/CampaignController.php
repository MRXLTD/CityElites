<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\ContentNiche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CampaignController extends Controller
{
    /**
     * Fixed output size for an uploaded-and-cropped campaign cover image —
     * exactly 16:9, matching the crop frame the wizard shows the brand.
     */
    private const COVER_IMAGE_WIDTH = 1200;

    private const COVER_IMAGE_HEIGHT = 675;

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
            'activeCampaigns' => $campaigns->where('status', 'active')->values(),
            'inactiveCampaigns' => $campaigns->where('status', 'inactive')->values(),
            'niches' => $niches,
        ]);
    }

    /**
     * Campaign data for the edit action-sheet (components/campaign-edit-
     * wizard.blade.php) to populate itself with — that sheet is a single
     * shared instance reused for whichever campaign's "Edit Campaign"
     * link was clicked (same pattern components/campaign-edit-sheet.blade.php
     * already uses for its own smaller manage-menu), not a per-campaign
     * server-rendered page, so this returns JSON rather than a view.
     * Content niches aren't included here — the sheet's niche checkboxes
     * are already rendered once, server-side, on the campaigns index page
     * itself (same $niches CampaignController::index() already passes
     * that view), populateEditWizard() just checks/unchecks them by id.
     */
    public function edit(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $campaign->load(['niches', 'platforms']);

        return response()->json([
            'id' => $campaign->id,
            'name' => $campaign->name,
            'description' => $campaign->description,
            'feature_image' => $campaign->feature_image,
            'feature_image_url' => $campaign->feature_image ? $campaign->featureImageUrl() : null,
            'is_featured' => $campaign->is_featured,
            'collaboration_type' => $campaign->collaboration_type,
            'brand_brief' => $campaign->brand_brief,
            'payment_type' => $campaign->payment_type,
            'cash_amount' => $campaign->cash_amount !== null ? (int) $campaign->cash_amount : null,
            'cash_description' => $campaign->cash_description,
            'comped_description' => $campaign->comped_description,
            'capacity_mode' => $campaign->capacity_mode,
            'total_slots' => $campaign->total_slots,
            'min_followers' => $campaign->min_followers,
            'allow_ineligible_to_apply' => $campaign->allow_ineligible_to_apply,
            'niche_ids' => $campaign->niches->pluck('content_niche_id')->values(),
            'platforms' => $campaign->platforms->pluck('platform')->values(),
        ]);
    }

    /**
     * Same field set/validation as store() — a campaign's cover image
     * isn't required here (unlike creation) since one is already set;
     * only re-validated if the brand actually replaced it via the same
     * upload-and-crop flow (uploadCoverImage()), which produces the same
     * "storage/campaigns/{uuid}.webp" path shape either way.
     */
    public function update(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:5', 'max:30'],
            'description' => ['required', 'string', 'min:30', 'max:200'],
            'feature_image' => ['nullable', 'string', 'regex:/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/'],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'collaboration_type' => ['required', 'in:advertisement,review'],
            'brand_brief' => ['required', 'string', 'min:30', 'max:500'],
            'payment_type' => ['required', 'in:cash,comped,both'],
            'cash_amount' => ['nullable', 'integer', 'min:0', 'required_if:payment_type,cash,both'],
            'cash_description' => ['nullable', 'string', 'min:30', 'max:200', 'required_if:payment_type,cash,both'],
            'comped_description' => ['nullable', 'string', 'min:30', 'max:200', 'required_if:payment_type,comped'],
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],
            'min_followers' => ['nullable', 'integer', 'min:0'],
            'allow_ineligible_to_apply' => ['boolean'],
            'niches' => ['required', 'array', 'min:1'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:instagram,tiktok,youtube,facebook,x'],
        ]);

        DB::transaction(function () use ($campaign, $validated) {

            $campaign->update([
                'name' => $validated['name'],
                'description' => $validated['description'],
                'feature_image' => $validated['feature_image'] ?? $campaign->feature_image,
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => $validated['brand_brief'],
                'payment_type' => $validated['payment_type'],
                'cash_amount' => $validated['cash_amount'] ?? null,
                'cash_description' => $validated['cash_description'] ?? null,
                'comped_description' => $validated['comped_description'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
                'min_followers' => $validated['min_followers'] ?? null,
                'allow_ineligible_to_apply' => $validated['allow_ineligible_to_apply'] ?? false,
            ]);

            $campaign->niches()->delete();
            $campaign->platforms()->delete();

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
            }

            foreach ($validated['platforms'] as $platform) {
                $campaign->platforms()->create(['platform' => $platform]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Campaign updated!',
            'redirect' => route('brand.campaigns.index'),
        ]);
    }

    /**
     * Flips active <-> inactive — the only two statuses the brand-facing
     * UI ever sets (see brand/campaigns/index.blade.php's Active/Inactive
     * split). Deliberately a toggle rather than accepting an arbitrary
     * status value from the client: the campaign-edit action-sheet only
     * ever offers "the other one" as a single button.
     */
    public function toggleStatus(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $campaign->update([
            'status' => $campaign->status === 'active' ? 'inactive' : 'active',
        ]);

        return response()->json([
            'success' => true,
            'status' => $campaign->status,
        ]);
    }

    /**
     * offers/campaign_niches/campaign_platforms all cascade-delete at the
     * DB level (see their migrations' cascadeOnDelete()), so a plain
     * delete() here is enough — no manual cleanup of child rows needed.
     */
    public function destroy(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeCampaign($request, $campaign);

        $campaign->delete();

        return response()->json(['success' => true]);
    }

    private function authorizeCampaign(Request $request, Campaign $campaign): void
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);
        abort_unless($campaign->brand_profile_id === $user->brandProfile?->id, 403);
    }

    /**
     * Crops an uploaded photo to the campaign's 16:9 cover image, per the
     * rectangle (in the original image's own pixel coordinates) the brand
     * framed client-side in the wizard's crop sheet, and saves it as
     * .webp. Deliberately a separate request from CampaignController::
     * store() — the wizard uploads as soon as the brand presses Crop in
     * step 1, before the campaign itself exists, so the resulting path
     * just travels in the Publish payload afterward like any other field.
     * (A cover image uploaded this way but never published is an orphaned
     * file with no campaign referencing it — accepted as a minor storage
     * cost rather than building cleanup/GC for it.)
     */
    public function uploadCoverImage(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'crop_x' => ['required', 'numeric', 'min:0'],
            'crop_y' => ['required', 'numeric', 'min:0'],
            'crop_width' => ['required', 'numeric', 'min:1'],
            'crop_height' => ['required', 'numeric', 'min:1'],
        ]);

        // imagecreatefromstring auto-detects the actual format rather than
        // trusting the extension/mime — covers everything GD can decode
        // (jpeg/png/webp/gif/bmp) through one call.
        $sourceImage = @imagecreatefromstring(file_get_contents($validated['image']->getRealPath()));

        if (! $sourceImage) {
            return response()->json([
                'message' => 'That image could not be processed. Please choose a JPEG, PNG, or WEBP photo.',
            ], 422);
        }

        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);

        // The client computes this rectangle from natural image dimensions
        // it read itself — never trust client-supplied geometry outright,
        // clamp it back inside the actual decoded image bounds.
        $cropX = (int) max(0, min($validated['crop_x'], $sourceWidth - 1));
        $cropY = (int) max(0, min($validated['crop_y'], $sourceHeight - 1));
        $cropWidth = (int) max(1, min($validated['crop_width'], $sourceWidth - $cropX));
        $cropHeight = (int) max(1, min($validated['crop_height'], $sourceHeight - $cropY));

        $output = imagecreatetruecolor(self::COVER_IMAGE_WIDTH, self::COVER_IMAGE_HEIGHT);

        imagecopyresampled(
            $output,
            $sourceImage,
            0,
            0,
            $cropX,
            $cropY,
            self::COVER_IMAGE_WIDTH,
            self::COVER_IMAGE_HEIGHT,
            $cropWidth,
            $cropHeight
        );

        imagedestroy($sourceImage);

        $filename = Str::uuid().'.webp';

        Storage::disk('public')->makeDirectory('campaigns');
        imagewebp($output, Storage::disk('public')->path('campaigns/'.$filename), 82);
        imagedestroy($output);

        $relativePath = 'storage/campaigns/'.$filename;

        return response()->json([
            'success' => true,
            'path' => $relativePath,
            'url' => asset($relativePath),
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
            'name' => ['required', 'string', 'min:5', 'max:30'],
            'description' => ['required', 'string', 'min:30', 'max:200'],
            // Must be exactly the path shape uploadCoverImage() itself
            // generates — never a client-supplied arbitrary path — so this
            // rejects anything that isn't one of our own generated
            // filenames rather than trusting the string outright.
            'feature_image' => ['required', 'string', 'regex:/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/'],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'collaboration_type' => ['required', 'in:advertisement,review'],
            'brand_brief' => ['required', 'string', 'min:30', 'max:500'],
            'payment_type' => ['required', 'in:cash,comped,both'],
            'cash_amount' => ['nullable', 'integer', 'min:0', 'required_if:payment_type,cash,both'],
            'cash_description' => ['nullable', 'string', 'min:30', 'max:200', 'required_if:payment_type,cash,both'],
            // "both" doesn't require this — the cash description field
            // covers it as one combined description instead (see the
            // wizard's updateCashDescriptionLabel(), and cash_description
            // below staying required_if:...,cash,both).
            'comped_description' => ['nullable', 'string', 'min:30', 'max:200', 'required_if:payment_type,comped'],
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
                'description' => $validated['description'],
                'feature_image' => $validated['feature_image'],
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'collaboration_type' => $validated['collaboration_type'],
                'brand_brief' => $validated['brand_brief'],
                'payment_type' => $validated['payment_type'],
                'cash_amount' => $validated['cash_amount'] ?? null,
                'cash_description' => $validated['cash_description'] ?? null,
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

        // Shown as the "Success Box" action-sheet (#menu-success in
        // components/action-sheets.blade.php) on the offers index page,
        // not the usual app_success toast — see the script block in
        // brand/campaigns/offers/index.blade.php that reads this flag.
        session()->flash('campaign_created_offer_prompt', true);

        return response()->json([
            'success' => true,
            'message' => 'Your campaign has been created!',
            'redirect' => route('brand.campaigns.offers.index', $campaign),
        ]);
    }
}
