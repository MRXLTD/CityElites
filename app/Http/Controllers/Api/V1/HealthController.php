<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Health check
     *
     * Public liveness probe for uptime monitors and for clients that want to
     * detect an outage before showing an error.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'version' => (string) config('scramble.info.version'),
            'time' => now()->toIso8601String(),
        ]);
    }
}
