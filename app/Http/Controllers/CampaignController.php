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

        $today = now()->toDateString();

        // Each card shows niches, offer count, and applicant count (with
        // pending broken out separately, since that's the actionable
        // number until offer management — accept/reject — exists) —
        // eager-loaded/counted here so the card partial never issues its
        // own per-campaign queries in the loop. future_offers_count feeds
        // the Ended grouping below: a campaign with offers, none of which
        // are still bookable, is "Ended" — same "still bookable" test
        // CampaignDiscoveryController already applies for its own
        // "discoverable until the last offer's last day" rule, just
        // inverted and counted here instead of filtered there.
        $campaigns = $profile->campaigns()
            ->with('niches.contentNiche')
            ->withCount([
                'offers',
                'offers as future_offers_count' => function ($query) use ($today) {
                    $query->where(function ($inner) use ($today) {
                        $inner->whereNull('visit_window_end')
                            ->orWhereDate('visit_window_end', '>=', $today);
                    });
                },
                'applications',
                'applications as pending_applications_count' => function ($query) {
                    $query->where('status', 'pending');
                },
            ])
            ->latest()
            ->get();

        // Ended takes priority over the brand's own Active/Inactive
        // toggle — a campaign with no bookable dates left can't
        // meaningfully be shown as "Active" regardless of that flag.
        // A campaign with zero offers at all is never "Ended" (nothing
        // has passed yet) — it stays wherever its own status puts it.
        $isEnded = fn ($campaign) => $campaign->offers_count > 0 && $campaign->future_offers_count === 0;

        $endedCampaigns = $campaigns->filter($isEnded)->values();
        $liveCampaigns = $campaigns->reject($isEnded);

        $niches = ContentNiche::orderBy('sort_order')->get();

        return view('brand.campaigns.index', [
            'activeCampaigns' => $liveCampaigns->where('status', 'active')->values(),
            'inactiveCampaigns' => $liveCampaigns->where('status', 'inactive')->values(),
            'endedCampaigns' => $endedCampaigns,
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

        $campaign->load('niches');

        return response()->json([
            'id' => $campaign->id,
            'name' => $campaign->name,
            'description' => $campaign->description,
            'feature_image' => $campaign->feature_image,
            'feature_image_url' => $campaign->feature_image ? $campaign->featureImageUrl() : null,
            'is_featured' => $campaign->is_featured,
            'capacity_mode' => $campaign->capacity_mode,
            'total_slots' => $campaign->total_slots,
            'niche_ids' => $campaign->niches->pluck('content_niche_id')->values(),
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
            'description' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            'feature_image' => ['nullable', 'string', 'regex:/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/'],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],
            'niches' => ['required', 'array', 'min:1'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
        ]);

        // The edit wizard locks capacity_mode client-side once a campaign
        // exists (campaign-edit-wizard.blade.php's own lockedCapacityMode)
        // — the server never re-checked that, so a crafted/buggy request
        // could flip it after offers already have their own slot data set,
        // orphaning whichever mode's numbers stop being read. update() only
        // ever runs on an existing campaign, so the current value is always
        // the only legitimate one here.
        abort_if(
            $validated['capacity_mode'] !== $campaign->capacity_mode,
            422,
            'Capacity mode cannot be changed once a campaign has been created.'
        );

        DB::transaction(function () use ($campaign, $validated) {

            $campaign->update([
                'name' => $validated['name'],
                'description' => $validated['description'],
                'feature_image' => $validated['feature_image'] ?? $campaign->feature_image,
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
            ]);

            $campaign->niches()->delete();

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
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
     * offers/campaign_niches all cascade-delete at the DB level (see
     * their migrations' cascadeOnDelete()), so a plain delete() here is
     * enough — no manual cleanup of child rows needed. (campaign_platforms
     * doesn't exist — platforms live on Offer, not Campaign; dropped by
     * migration 2026_08_19_000400_drop_campaign_platforms_table.)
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
     * Creates the Campaign only — name, description, cover image,
     * content niches (the shared theme), and capacity. Collaboration
     * type, brand brief, payment, reach/platform requirements, and each
     * offer's own cover image all live on Offer now (see the Twenty-
     * second-round rearchitecture in CLAUDE.md — different offers within
     * one campaign can genuinely differ). Offers are added afterward
     * from the campaign's own Offers page, so this redirects there
     * instead of the campaigns list.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:5', 'max:30'],
            'description' => ['required', 'string', 'min:'.config('app.description_min_length'), 'max:'.config('app.description_max_length')],
            // Must be exactly the path shape uploadCoverImage() itself
            // generates — never a client-supplied arbitrary path — so this
            // rejects anything that isn't one of our own generated
            // filenames rather than trusting the string outright.
            'feature_image' => ['required', 'string', 'regex:/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/'],
            'is_featured' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity_mode' => ['required', 'in:campaign,offer'],
            'total_slots' => ['nullable', 'integer', 'min:1', 'required_if:capacity_mode,campaign'],
            'niches' => ['required', 'array', 'min:1'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
        ]);

        $campaign = DB::transaction(function () use ($profile, $validated) {

            $campaign = $profile->campaigns()->create([
                'name' => $validated['name'],
                'description' => $validated['description'],
                'feature_image' => $validated['feature_image'],
                'is_featured' => $validated['is_featured'] ?? false,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
                'capacity_mode' => $validated['capacity_mode'],
                'total_slots' => $validated['total_slots'] ?? null,
            ]);

            foreach ($validated['niches'] as $nicheId) {
                $campaign->niches()->create(['content_niche_id' => $nicheId]);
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
