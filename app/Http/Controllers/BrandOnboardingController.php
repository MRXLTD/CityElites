<?php

namespace App\Http\Controllers;

use App\Services\LocationIqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandOnboardingController extends Controller
{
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
            'existingLocation' => $profile->locations()->first(),
        ]);
    }

    public function searchLocation(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $query = trim((string) $request->query('q', ''));

        return response()->json($this->locationIqService->search($query));
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'brand', 403);

        $profile = $user->brandProfile;

        abort_unless($profile, 404);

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

        $profile->locations()->delete();

        $profile->locations()->create([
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

        $profile->update([
            'profile_completed_at' => now(),
        ]);

        session()->flash(
            'app_success',
            'Your brand profile is complete! Welcome to Influencer.'
        );

        return response()->json([
            'success' => true,
            'message' => 'Your brand profile is complete!',
            'redirect' => route('dashboard'),
        ]);
    }
}
