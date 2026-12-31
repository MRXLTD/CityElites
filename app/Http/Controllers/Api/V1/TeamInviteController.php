<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Team\Team;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The link in the email that asks somebody into a brand's team. */
class TeamInviteController extends Controller
{
    public function __construct(private readonly Team $team) {}

    /**
     * Read a team invitation
     *
     * `invalid_invite` once it was used, withdrawn or two weeks old. `known`:
     * the address logs in already, so no name is needed.
     *
     * @unauthenticated
     *
     * @response array{brand: string, image_url: string|null, by: string|null, email: string, known: bool}
     */
    public function show(string $token): JsonResponse
    {
        $invite = $this->team->invitation($token);

        return response()->json([
            'brand' => (string) $invite->brand->business_name,
            'image_url' => $invite->brand->profileImageUrl(),
            'by' => $invite->inviter === null ? null : (string) $invite->inviter->name,
            'email' => (string) $invite->email,
            'known' => User::findByEmail($invite->email) !== null,
        ]);
    }

    /**
     * Join a team
     *
     * With the link's `token`, and a `name` when the address has no login yet.
     * Accepts the terms and logs in, as Log in does (`device_name` for a
     * bearer token): later they log in with their email.
     *
     * @unauthenticated
     *
     * @response array{user: UserResource, token: string|null}
     */
    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            /** Needed when the address has no login yet. */
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $invite = $this->team->invitation($data['token']);
        if (blank($data['name'] ?? null) && User::findByEmail($invite->email) === null) {
            throw ValidationException::withMessages(['name' => w('Add your name.')]);
        }
        $user = $this->team->accept($data['token'], $data['name'] ?? null);

        return response()->json(['user' => new UserResource($user), 'token' => JoinController::startSession($user, $request)]);
    }
}
