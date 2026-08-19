<?php

namespace App\Http\Controllers;

use App\Models\AudienceSegment;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InfluencerOnboardingController extends Controller
{
    // Same square-crop convention as BrandOnboardingController's own
    // profile picture upload — see that class for the full reasoning.
    private const PROFILE_IMAGE_SIZE = 500;

    public function uploadProfileImage(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            'crop_x' => ['required', 'numeric', 'min:0'],
            'crop_y' => ['required', 'numeric', 'min:0'],
            'crop_width' => ['required', 'numeric', 'min:1'],
            'crop_height' => ['required', 'numeric', 'min:1'],
        ]);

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

        Storage::disk('public')->makeDirectory('influencers');
        imagewebp($output, Storage::disk('public')->path('influencers/'.$filename), 82);
        imagedestroy($output);

        $relativePath = 'storage/influencers/'.$filename;

        $profile->update(['profile_image' => $relativePath]);

        return response()->json([
            'success' => true,
            'path' => $relativePath,
            'url' => asset($relativePath),
        ]);
    }

    public function updateAboutYou(Request $request)
{
    $user = $request->user();

    abort_unless(
        $user && $user->account_type === 'influencer',
        403
    );

    if (! $user->influencerProfile?->profile_image) {
        return response()->json([
            'message' => 'Please upload a profile picture.',
        ], 422);
    }

    if ($request->filled('phone')) {
        $request->merge([
            'phone' => preg_replace('/\s+/', '', $request->input('phone')),
        ]);
    }

    $validated = $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'known_as' => ['nullable', 'string', 'max:255'],
        'phone' => [
            'required',
            'string',
            'max:30',
            'regex:/^\+[1-9][0-9().-]{6,28}$/',
        ],
        'locations' => ['required', 'array', 'min:1', 'max:3'],
        'locations.*.id' => [
            'required',
            'integer',
            'exists:locations,id',
        ],
    ]);

    DB::transaction(function () use ($user, $validated) {

        $user->update([
            'name' => $validated['name'],
        ]);

        $profile = InfluencerProfile::updateOrCreate(
			['user_id' => $user->id],
			[
				'known_as' => $validated['known_as'] ?? null,
				'phone' => $validated['phone'],
			]
		);

        $profile->locations()->delete();

        foreach ($validated['locations'] as $index => $location) {
            $profile->locations()->create([
                'location_id' => $location['id'],
                'sort_order' => $index + 1,
            ]);
        }
    });

    return response()->json([
        'success' => true,
        'message' => 'Your details have been saved.',
    ]);
}
public function socials(Request $request)
{
    $user = $request->user();

    abort_unless(
        $user && $user->account_type === 'influencer',
        403
    );

    $profile = $user->influencerProfile;

    abort_unless($profile, 404);

    $socialAccounts = $profile->socials()
        ->orderBy('platform')
        ->get();

    return view('profile.socials', [
        'socialAccounts' => $socialAccounts,
    ]);
}

public function updateSocials(Request $request)
{
    $user = $request->user();

    abort_unless(
        $user && $user->account_type === 'influencer',
        403
    );

    $profile = $user->influencerProfile;

    abort_unless($profile, 404);

    if (is_array($request->input('socials'))) {
        $request->merge([
            'socials' => collect($request->input('socials'))
                ->map(function ($social) {
                    if (isset($social['username'])) {
                        $social['username'] = ltrim($social['username'], '@');
                    }

                    return $social;
                })
                ->all(),
        ]);
    }

    $validated = $request->validate([
        'socials' => ['required', 'array', 'min:1'],
        'socials.*.platform' => [
            'required',
            'string',
            'in:instagram,tiktok,youtube,facebook,x',
        ],
        'socials.*.username' => [
            'required',
            'string',
            'max:255',
        ],
        'socials.*.following_count' => [
            'required',
            'integer',
            'min:0',
        ],
    ]);

    DB::transaction(function () use ($profile, $validated) {

        $profile->socials()->delete();

        foreach ($validated['socials'] as $social) {
            $profile->socials()->create([
                'platform' => $social['platform'],
                'username' => $social['username'],
                'following_count' => $social['following_count'],
            ]);
        }
    });

    return response()->json([
        'success' => true,
        'message' => 'Your social accounts have been saved.',
    ]);
}

public function content(Request $request)
{
    $user = $request->user();

    abort_unless(
        $user && $user->account_type === 'influencer',
        403
    );

    $profile = $user->influencerProfile;

    abort_unless($profile, 404);

    $niches = ContentNiche::orderBy('sort_order')->get();
    $audienceSegments = AudienceSegment::orderBy('sort_order')->get();

    $selectedNicheIds = $profile->niches()
        ->pluck('content_niche_id')
        ->all();

    $selectedAudienceIds = $profile->audiences()
        ->pluck('audience_segment_id')
        ->all();

    return view('profile.content', [
        'niches' => $niches,
        'audienceSegments' => $audienceSegments,
        'selectedNicheIds' => $selectedNicheIds,
        'selectedAudienceIds' => $selectedAudienceIds,
    ]);
}

public function updateContent(Request $request)
{
    $user = $request->user();

    abort_unless(
        $user && $user->account_type === 'influencer',
        403
    );

    $profile = $user->influencerProfile;

    abort_unless($profile, 404);

    $validated = $request->validate([
        'niches' => ['required', 'array', 'min:1', 'max:6'],
        'niches.*.id' => [
            'required',
            'integer',
            'exists:content_niches,id',
        ],
        'audiences' => ['required', 'array', 'min:1'],
        'audiences.*.id' => [
            'required',
            'integer',
            'exists:audience_segments,id',
        ],
    ]);

    DB::transaction(function () use ($profile, $validated) {

        $profile->niches()->delete();

        foreach ($validated['niches'] as $niche) {
            $profile->niches()->create([
                'content_niche_id' => $niche['id'],
            ]);
        }

        $profile->audiences()->delete();

        foreach ($validated['audiences'] as $audience) {
            $profile->audiences()->create([
                'audience_segment_id' => $audience['id'],
            ]);
        }

        $profile->update([
            'profile_completed_at' => now(),
        ]);
    });

    session()->flash(
        'app_success',
        'Your profile is complete! Welcome to '.config('app.name').'.'
    );

    return response()->json([
        'success' => true,
        'message' => 'Your profile is complete!',
        'redirect' => route('dashboard'),
    ]);
}
}