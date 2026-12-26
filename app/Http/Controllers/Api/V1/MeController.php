<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Stats\Usage;
use App\Domain\Team\Acting;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * Current user
     *
     * The signed-in account, from either a session cookie (web) or a bearer
     * token (native apps).
     */
    public function __invoke(Request $request): UserResource
    {
        Usage::day(Acting::login($request));

        return new UserResource($request->user());
    }
}
