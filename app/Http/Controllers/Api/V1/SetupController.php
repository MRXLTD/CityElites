<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Membership\Setup;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SetupController extends Controller
{
    /**
     * Confirm a setup step
     *
     * The first time a member logs in, the app asks for what `GET /me` lists in
     * `setup`, one step at a time and none to skip. Save a step's fields with
     * the account's own endpoints, then confirm it here (422 while something is
     * missing). Creators: `photo`, `name` (their name and city), `socials` (one
     * account shown to be theirs), `birthday`, `phone`. Brands: `photo`,
     * `location`, `contact`. Confirming the last one accepts the terms and
     * opens the app; a brand then waits until our team has approved it.
     */
    public function __invoke(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate(['step' => ['required', 'string', Rule::in(Setup::steps($user))]]);
        Setup::confirm($user, $data['step']);

        return new UserResource($user->fresh());
    }
}
