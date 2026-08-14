<?php

namespace App\Http\Controllers;

use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $locations = Location::where('name', 'ilike', $query.'%')
            ->orderByDesc('population')
            ->limit(10)
            ->get(['id', 'name', 'country']);

        return response()->json($locations);
    }
}
