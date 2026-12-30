<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Languages;
use App\Domain\Identity\LoginCodes;
use App\Domain\Membership\Countries;
use App\Domain\Membership\MembershipException;
use App\Domain\Membership\MembershipService;
use App\Domain\Membership\Signup;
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
 * Joining. Creators ask and brands register; both confirm their email with a
 * code, which opens their account. A creator's waits under review, a brand
 * sets itself up first. All public but asking again.
 */
class JoinController extends Controller
{
    /**
     * Join options
     *
     * What the forms offer: countries, languages, niches, platforms, and their limits.
     *
     * @response array{countries: array<int, array{code: string, name: string}>, languages: array<int, array{code: string, name: string}>, max_languages: int, niches: array<int, array{id: int, name: string}>, max_niches: int, platforms: string[], min_platforms: int}
     *
     * @unauthenticated
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'countries' => Countries::choices(),
            'languages' => Languages::choices(),
            'max_languages' => Languages::MAX,
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => (string) $n->name])->all(),
            'max_niches' => InfluencerProfile::MAX_NICHES,
            'platforms' => AccountController::PLATFORMS,
            'min_platforms' => (int) config('membership.min_platforms'),
        ]);
    }

    /**
     * Find a city
     *
     * For the forms, while somebody types: names in that country that begin like
     * `q`, the largest city first. Without `q`: its largest cities.
     *
     * @return array{data: list<array{id: int, name: string, country: string|null}>}
     *
     * @unauthenticated
     */
    public function cities(Request $request): array
    {
        $data = $request->validate([
            /** A two-letter code from GET /join/options. */
            'country' => ['required', 'string', 'size:2'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return ['data' => Countries::open($data['country']) ? Location::startingWith(trim((string) ($data['q'] ?? '')), strtoupper((string) $data['country'])) : []];
    }

    /**
     * Request membership
     *
     * A creator's request. Emails a 6-digit code to confirm the address;
     * nothing is stored until it is entered (POST /join/verify). Always answers
     * 202, the same for any address (one that already has an account gets a
     * login code), so nobody can probe who is a member.
     *
     * @response 202 array{status: string, resend_after: int}
     *
     * @unauthenticated
     */
    public function store(JoinRequest $request, Signup $signup): JsonResponse
    {
        $signup->start('creator', $request->validated(), $request->ip());

        return response()->json(['status' => 'sent', 'resend_after' => LoginCodes::RESEND_SECONDS], 202);
    }

    /**
     * Register a brand
     *
     * As Request membership, for a brand: the code opens its account, and the
     * first setup follows.
     *
     * @response 202 array{status: string, resend_after: int}
     *
     * @unauthenticated
     */
    public function brand(Request $request, Signup $signup): JsonResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'min:2', 'max:255'],
            /** The person registering. */
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            /** From GET /join/cities, in one of the countries of GET /join/options. */
            'city_id' => Countries::cityRules(),
            /** The code of the brand whose link they came with (`/join/brand?from=…`); an unknown one is ignored. */
            'from' => ['nullable', 'string', 'max:12'],
        ]);
        $signup->start('brand', $data, $request->ip());

        return response()->json(['status' => 'sent', 'resend_after' => LoginCodes::RESEND_SECONDS], 202);
    }

    /**
     * Confirm the email
     *
     * Opens the account and signs in (as Log in; `device_name` for a bearer
     * token). Five wrong tries spend the code.
     *
     * @response array{user: UserResource, token: string|null}
     *
     * @unauthenticated
     */
    public function verify(Request $request, Signup $signup): JsonResponse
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

    /**
     * What I asked with
     *
     * A creator's last request, to look over before they ask again.
     *
     * @response array{name: string, born_on: string|null, city: array{id: int, name: string, country_code: string|null}|null, socials: array<int, array{platform: string, username: string}>, languages: string[], niche_ids: int[]}
     */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $creator = $user->influencerProfile;
        abort_if($creator === null, 404);
        $city = $creator->locations()->with('location')->orderBy('sort_order')->first()?->location;

        return response()->json([
            'name' => (string) $user->name,
            'born_on' => $creator->born_on?->toDateString(),
            'city' => $city ? ['id' => (int) $city->id, 'name' => (string) $city->name, 'country_code' => $city->country_code] : null,
            'socials' => $creator->socials()->orderBy('id')->get()->map(fn ($s) => ['platform' => (string) $s->platform, 'username' => (string) $s->username])->all(),
            'languages' => Languages::of($creator),
            'niche_ids' => $creator->niches()->orderBy('id')->pluck('content_niche_id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    /**
     * Ask again
     *
     * Once `ask_again_at` has passed. A creator sends the form once more (the
     * fields of Request membership, without the email); a brand sends nothing
     * and goes through its first setup again.
     */
    public function again(Request $request, MembershipService $membership): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->account_type, ['influencer', 'brand'], true), 404);
        try {
            $membership->askAgain($user, $user->account_type === 'influencer' ? $request->validate(JoinRequest::creator()) : null);
        } catch (MembershipException $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 422);
        }

        return (new UserResource($user->fresh()))->response();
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
