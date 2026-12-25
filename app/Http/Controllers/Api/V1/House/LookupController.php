<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ContentNiche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    /**
     * Builder options
     *
     * Niches, the brand's own locations and the limits the builder must obey.
     *
     * @response array{niches: array<int, array{id: int, name: string}>, platforms: list<string>, locations: array<int, array{id: int, label: string, address: string, city: string|null}>, limits: array{min_followers: int, description_min: int, description_max: int, max_niches: int}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);

        return response()->json([
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => (string) $n->name])->all(),
            'platforms' => ClubController::PLATFORMS,
            'locations' => $brand->locations->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->label(), 'address' => (string) $l->formatted_address, 'city' => $l->city])->values()->all(),
            'limits' => [
                'min_followers' => (int) config('app.min_followers_threshold'),
                'description_min' => (int) config('app.description_min_length'),
                'description_max' => (int) config('app.description_max_length'),
                'max_niches' => Campaign::MAX_NICHES,
            ],
        ]);
    }
}
