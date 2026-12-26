<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Stats\Usage;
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
     * returns 401, so clients can ask at start-up without logging an error. A
     * suspended member is still one (`user.suspended`): the app only shows that.
     *
     * @unauthenticated
     *
     * @response array{user: UserResource|null}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        if ($user?->mayLogIn()) {
            Usage::day($user);
        }

        return response()->json(['user' => $user?->mayLogIn() ? new UserResource($user) : null]);
    }
}
