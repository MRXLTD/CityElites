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
use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Joining. Creators and brands ask the same way: a short form and a code that
 * confirms their email and opens their account, under review until our team
 * has answered. All public but asking again.
 */
class JoinController extends Controller
{
    /**
     * Join options
     *
     * What the forms offer: countries, languages, niches, platforms, and their limits.
     *
     * @response array{countries: array<int, array{code: string, name: string}>, languages: array<int, array{code: string, name: string}>, max_languages: int, niches: array<int, array{id: int, name: string}>, max_niches: int, platforms: string[], min_platforms: int, min_platforms_brand: int}
     *
     * @unauthenticated
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'countries' => Countries::choices(),
            'languages' => Languages::choices(),
            'max_languages' => Languages::MAX,
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => $n->label()])->all(),
            'max_niches' => InfluencerProfile::MAX_NICHES,
            'platforms' => AccountController::PLATFORMS,
            'min_platforms' => (int) config('membership.min_platforms'),
            'min_platforms_brand' => (int) config('membership.min_platforms_brand'),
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
     * Request brand access
     *
     * As Request membership, for a brand.
     *
     * @response 202 array{status: string, resend_after: int}
     *
     * @unauthenticated
     */
    public function brand(Request $request, Signup $signup): JsonResponse
    {
        $old = AppVersion::isBefore($request, AppVersion::BRANDS_ASK_LIKE_CREATORS);
        $data = $request->validate([
            'business_name' => ['required', 'string', 'min:2', 'max:255'],
            /** The person asking. */
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            /** From GET /join/cities, in one of the countries of GET /join/options. */
            'city_id' => Countries::cityRules(),
            /** The brand's own; at least `min_platforms_brand` of GET /join/options. */
            'socials' => [$old ? 'nullable' : 'required', 'array', 'min:'.config('membership.min_platforms_brand'), 'max:5'],
            'socials.*.platform' => ['required', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:60'],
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
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => w('That code is not right or has expired.')]], 422);
        }

        return response()->json(['user' => new UserResource($user), 'token' => self::startSession($user, $request)]);
    }

    /**
     * What I asked with
     *
     * Their last request, to look over before they ask again. What only a creator
     * says (birthday, languages, niches) is empty for a brand.
     *
     * @response array{name: string, business_name: string|null, born_on: string|null, city: array{id: int, name: string, country_code: string|null}|null, socials: array<int, array{platform: string, username: string}>, languages: string[], niche_ids: int[]}
     */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $creator = $user->influencerProfile;
        $brand = $user->brandProfile;
        abort_if($creator === null && $brand === null, 404);
        $city = $creator ? $creator->locations()->with('location')->orderBy('sort_order')->first()?->location : Location::query()->find((int) $brand->city_id);
        $socials = $creator ? $creator->socials()->orderBy('id')->get(['platform', 'username'])->toArray() : ($brand->socials ?? []);

        return response()->json([
            'name' => (string) ($brand ? ($brand->contact_name ?: $user->name) : $user->name),
            'business_name' => $brand?->business_name,
            'born_on' => $creator?->born_on?->toDateString(),
            'city' => $city ? ['id' => (int) $city->id, 'name' => (string) $city->name, 'country_code' => $city->country_code] : null,
            'socials' => array_map(fn (array $s) => ['platform' => (string) $s['platform'], 'username' => (string) $s['username']], $socials),
            'languages' => $creator ? Languages::of($creator) : [],
            'niche_ids' => $creator === null ? [] : $creator->niches()->orderBy('id')->pluck('content_niche_id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    /**
     * Ask again
     *
     * Once `ask_again_at` has passed: the form once more, without the email (the
     * fields of Request membership, or of Request brand access). A brand that
     * sends nothing asks with what it said the last time.
     */
    public function again(Request $request, MembershipService $membership): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->account_type, ['influencer', 'brand'], true), 404);
        try {
            $membership->askAgain($user, match (true) {
                $user->account_type === 'influencer' => $request->validate(JoinRequest::creator()),
                $request->has('business_name') => $request->validate(JoinRequest::brand()),
                default => null,
            });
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
