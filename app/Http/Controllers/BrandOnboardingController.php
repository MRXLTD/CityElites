<?php

namespace App\Http\Controllers;

use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Services\LocationIqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BrandOnboardingController extends Controller
{
    // Square, unlike CampaignController's 1200x675 cover-image crop — a
    // profile picture is shown in circular/square avatar contexts, not a
    // wide hero banner. Its own directory ("storage/brands/{uuid}.webp")
    // keeps it out of "storage/campaigns/" so the two upload endpoints'
    // generated paths can never collide or be confused for one another.
    private const PROFILE_IMAGE_SIZE = 500;

    public function __construct(
        protected LocationIqService $locationIqService
    ) {
    }

    public function location(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        return view('brand.onboarding.location', [
            'locations' => $profile->locations()->orderBy('id')->get(),
            'profileImageUrl' => $profile->profileImageUrl(),
            'maxLocations' => BrandProfile::MAX_LOCATIONS,
        ]);
    }

    public function searchLocation(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $query = trim((string) $request->query('q', ''));

        return response()->json($this->locationIqService->search($query));
    }

    /**
     * Adds one more location rather than replacing the set — up to
     * BrandProfile::MAX_LOCATIONS total. Deliberately no separate "is this
     * a duplicate address" check: LocationIQ's own external_id/place_id
     * would be the natural de-dupe key, but a brand re-adding the exact
     * same address twice is harmless (just two identical rows), not worth
     * the extra validation complexity for a case that doesn't actually
     * break anything downstream.
     */
    public function addLocation(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        if ($profile->locations()->count() >= BrandProfile::MAX_LOCATIONS) {
            return response()->json([
                'message' => 'You can add up to '.BrandProfile::MAX_LOCATIONS.' locations.',
            ], 422);
        }

        $validated = $request->validate([
            'formatted_address' => ['required', 'string', 'max:500'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'admin_area' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:2'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'place_id' => ['nullable', 'string', 'max:255'],
        ]);

        $location = $profile->locations()->create([
            'formatted_address' => $validated['formatted_address'],
            'address_line1' => $validated['address_line1'] ?? null,
            'city' => $validated['city'] ?? null,
            'admin_area' => $validated['admin_area'] ?? null,
            'country' => $validated['country'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'provider' => 'locationiq',
            'external_id' => $validated['place_id'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'location' => [
                'id' => $location->id,
                'formatted_address' => $location->formatted_address,
                'city' => $location->city,
                'display_label' => $location->displayLabel(),
            ],
        ]);
    }

    public function destroyLocation(Request $request, BrandLocation $brandLocation): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);
        abort_unless($brandLocation->brand_profile_id === $profile->id, 403);

        if ($profile->locations()->count() <= 1) {
            return response()->json([
                'message' => 'You need at least one business location.',
            ], 422);
        }

        if ($brandLocation->isInUse()) {
            return response()->json([
                'message' => 'This location is used by an offer or application and can\'t be removed. Update or remove those first.',
            ], 422);
        }

        $brandLocation->delete();

        return response()->json(['success' => true]);
    }

    public function uploadProfileImage(Request $request): JsonResponse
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

        // Same auto-detect-actual-format approach as CampaignController::
        // uploadCoverImage() — never trust the extension/mime, decode
        // whatever GD can actually make out of the bytes.
        $sourceImage = @imagecreatefromstring(file_get_contents($validated['image']->getRealPath()));

        if (! $sourceImage) {
            return response()->json([
                'message' => 'That image could not be processed. Please choose a JPEG, PNG, or WEBP photo.',
            ], 422);
        }

        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);

        $cropX = (int) max(0, min($validated['crop_x'], $sourceWidth - 1));
        $cropY = (int) max(0, min($validated['crop_y'], $sourceHeight - 1));
        $cropWidth = (int) max(1, min($validated['crop_width'], $sourceWidth - $cropX));
        $cropHeight = (int) max(1, min($validated['crop_height'], $sourceHeight - $cropY));

        $output = imagecreatetruecolor(self::PROFILE_IMAGE_SIZE, self::PROFILE_IMAGE_SIZE);

        imagecopyresampled(
            $output,
            $sourceImage,
            0,
            0,
            $cropX,
            $cropY,
            self::PROFILE_IMAGE_SIZE,
            self::PROFILE_IMAGE_SIZE,
            $cropWidth,
            $cropHeight
        );

        imagedestroy($sourceImage);

        $filename = Str::uuid().'.webp';

        Storage::disk('public')->makeDirectory('brands');
        imagewebp($output, Storage::disk('public')->path('brands/'.$filename), 82);
        imagedestroy($output);

        $relativePath = 'storage/brands/'.$filename;

        $user->brandProfile()->update(['profile_image' => $relativePath]);

        return response()->json([
            'success' => true,
            'path' => $relativePath,
            'url' => asset($relativePath),
        ]);
    }

    /**
     * The explicit final step — separate from addLocation()/
     * uploadProfileImage() (which just mutate state and re-render the
     * in-progress page) so the brand gets one deliberate "I'm done"
     * action rather than onboarding silently completing the moment both
     * conditions happen to be met.
     */
    public function complete(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        if (! $profile->profile_image) {
            return response()->json([
                'message' => 'Please upload a business profile picture.',
            ], 422);
        }

        if ($profile->locations()->count() === 0) {
            return response()->json([
                'message' => 'Please add at least one business location.',
            ], 422);
        }

        $profile->update(['profile_completed_at' => now()]);

        session()->flash(
            'app_success',
            'Your brand profile is complete! Welcome to '.config('app.name').'.'
        );

        return response()->json([
            'success' => true,
            'message' => 'Your brand profile is complete!',
            'redirect' => route('dashboard'),
        ]);
    }
}
