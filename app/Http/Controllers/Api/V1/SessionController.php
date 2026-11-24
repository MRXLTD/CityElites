<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    /**
     * Current session
     *
     * Who is signed in, or `user: null` for a guest. Unlike `/me` this never
     * returns 401, so clients can ask at start-up without logging an error.
     *
     * @unauthenticated
     *
     * @response array{user: UserResource|null}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        if ($user?->isSuspended()) {
            $user = null;
        }

        return response()->json(['user' => $user ? new UserResource($user) : null]);
    }
}
