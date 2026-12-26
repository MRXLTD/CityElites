<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\LoginCodes;
use App\Domain\Membership\BrandSignup;
use App\Domain\Membership\MembershipService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Join\JoinRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Joining: creators ask and wait for a review (approval emails their card);
 * brands register and start at once. All public.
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
     * @response array{niches: array<int, array{id: int, name: string}>, max_niches: int, platforms: string[]}
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => (string) $n->name])->all(),
            'max_niches' => InfluencerProfile::MAX_NICHES,
            'platforms' => AccountController::PLATFORMS,
        ]);
    }

    /**
     * Find a city
     *
     * For the request form, while somebody types: names that begin like `q`, the largest city first.
     *
     * @return array{data: list<array{id: int, name: string, country: string|null}>}
     */
    public function cities(Request $request): array
    {
        return ['data' => Location::startingWith(trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']))];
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
     * Register a brand
     *
     * Emails a 6-digit code to confirm the address; nothing is stored until
     * it is entered (POST /join/brand/verify). Always answers 202, the same for
     * any address (one that already has an account gets a login code).
     *
     * @response 202 array{status: string, resend_after: int}
     */
    public function brand(Request $request, BrandSignup $signup): JsonResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'min:2', 'max:255'],
            /** The person registering. */
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            /** The code of the brand whose link they came with (`/join/brand?from=…`); an unknown one is ignored. */
            'from' => ['nullable', 'string', 'max:12'],
        ]);
        $signup->start($data);

        return response()->json(['status' => 'sent', 'resend_after' => LoginCodes::RESEND_SECONDS], 202);
    }

    /**
     * Confirm a brand's email
     *
     * Opens the brand account and signs in (as Log in; `device_name` for a
     * bearer token). Five wrong tries spend the code.
     *
     * @response array{user: UserResource, token: string|null}
     */
    public function brandVerify(Request $request, BrandSignup $signup): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $signup->verify($data['email'], $data['code']);
        if (! $user || $user->isSuspended()) {
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => 'That code is not right or has expired.']], 422);
        }

        return response()->json(['user' => new UserResource($user), 'token' => self::startSession($user, $request)]);
    }

    /** A bearer token for a native app (`device_name`), else the web session. */
    public static function startSession(User $user, Request $request): ?string
    {
        if ($request->filled('device_name')) {
            return $user->createToken((string) $request->input('device_name'))->plainTextToken;
        }
        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return null;
    }
}
