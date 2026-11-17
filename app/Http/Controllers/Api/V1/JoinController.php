<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Membership\MembershipException;
use App\Domain\Membership\MembershipService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Join\AcceptRequest;
use App\Http\Requests\Api\V1\Join\JoinRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\ContentNiche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Joining the club: ask, wait for a review, accept the invitation. All public.
 *
 * @unauthenticated
 */
class JoinController extends Controller
{
    public function __construct(private readonly MembershipService $membership) {}

    /**
     * Join options
     *
     * Niches and limits for the request form.
     *
     * @response array{niches: array<int, array{id: int, name: string}>, platforms: string[], why_min: int, why_max: int}
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => (string) $n->name])->all(),
            'platforms' => ['instagram', 'tiktok', 'youtube'],
            'why_min' => 20,
            'why_max' => 500,
        ]);
    }

    /**
     * Request membership
     *
     * Always answers 202, whether the request was stored or the address
     * already has an account or an open request, so nobody can probe who is a
     * member. Five requests an hour per address.
     *
     * @response 202 array{status: string}
     */
    public function store(JoinRequest $request): JsonResponse
    {
        $this->membership->submit($request->validated(), $request->file('proof'), $request->ip());

        return response()->json(['status' => 'received'], 202);
    }

    /**
     * Read an invitation
     *
     * Checks an approval link before showing the set-password screen.
     *
     * @response array{type: string, name: string, email: string}
     */
    public function invitation(string $token): JsonResponse
    {
        try {
            $r = $this->membership->invitation($token);
        } catch (MembershipException $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 404);
        }

        return response()->json(['type' => $r->type, 'name' => $r->displayName(), 'email' => $r->email]);
    }

    /**
     * Accept an invitation
     *
     * Chooses a password, creates the account and signs the member in.
     *
     * @response array{user: UserResource, token: string|null}
     */
    public function accept(AcceptRequest $request): JsonResponse
    {
        try {
            $user = $this->membership->accept($request->string('token')->toString(), $request->string('password')->toString());
        } catch (MembershipException $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], $e->reason === 'email_taken' ? 409 : 404);
        }

        $token = null;
        if ($request->filled('device_name')) {
            $token = $user->createToken((string) $request->input('device_name'))->plainTextToken;
        } else {
            Auth::guard('web')->login($user);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
        }

        return response()->json(['user' => new UserResource($user), 'token' => $token], 201);
    }
}
