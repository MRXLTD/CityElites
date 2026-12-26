<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Membership\Setup;
use App\Domain\Team\Acting;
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
     * missing). Whoever has none chooses a `password` first, sent along here with
     * `password_confirmation`. Creators: `photo`, `name` (their name and city), `socials` (one
     * account), `birthday`, `phone`. Brands: `photo`,
     * `location`, `contact`. Confirming the last one accepts the terms and
     * opens the app; a brand then waits until our team has approved it.
     */
    public function __invoke(Request $request, ResetUserPassword $passwords): UserResource
    {
        $user = $request->user();
        $data = $request->validate([
            'step' => ['required', 'string', Rule::in(['password', ...Setup::steps($user)])],
            'password' => ['nullable', 'string', 'confirmed'],
        ]);
        // Only a first one: changing it asks for the old one or a code (PUT /account/password).
        if ($data['step'] === 'password' && ! Acting::login($request)->hasPassword()) {
            $passwords->reset(Acting::login($request), $request->only('password', 'password_confirmation'));
            $user->refresh();
        }
        Setup::confirm($user, $data['step']);

        return new UserResource($user->fresh());
    }
}
