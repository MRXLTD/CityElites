<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Identity\LoginCodes;
use App\Domain\Membership\Leaving;
use App\Domain\Membership\Setup;
use App\Domain\Social\AccountProof;
use App\Domain\Social\FollowerSync;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\User;
use App\Services\EmailChangeService;
use App\Services\ImageCropService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Account Settings for the v2 app: the same rules as the original
 * /account page (AccountSettingsController), as JSON.
 */
class AccountController extends Controller
{
    private const MAX_CITIES = 3;

    public const PROFILE_IMAGE_SIZE = 500;

    public const PLATFORMS = ['instagram', 'tiktok', 'youtube', 'facebook', 'x'];

    public const PHONE = 'regex:/^\+[1-9][0-9().-]{6,28}$/';

    /** A date of birth: a real one, of somebody old enough. @return list<mixed> */
    public static function birthday(): array
    {
        return ['date_format:Y-m-d', 'after:1900-01-01', function (string $attribute, mixed $value, \Closure $fail) {
            if (strtotime((string) $value) !== false && ! Setup::isOldEnough((string) $value)) {
                $fail(Setup::TOO_YOUNG);
            }
        }];
    }

    /**
     * Account details
     *
     * Everything the Account screen edits: names, contact, socials.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()));
    }

    /**
     * Update account details
     *
     * Creators: `name`, `known_as`, `phone` (starts with +; only our team sees
     * it), and until the first setup is done `born_on` (18 or older; after
     * that only an admin corrects it). Brands: `business_name`, `contact_name`,
     * `contact_phone`, and `own_name`, how the team knows the person signed in
     * (whoever registered the brand is its contact person: theirs is
     * `contact_name`). Both: `guests_see_profile`. The username cannot be
     * changed by members (user decision 2026-12-18; an admin can); a
     * `username` sent is ignored.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $brand = $user?->account_type === 'brand';
        $request->merge(array_filter([
            'contact_phone' => $request->has('contact_phone') ? preg_replace('/\s+/', '', (string) $request->input('contact_phone')) : null,
            'phone' => $request->has('phone') ? preg_replace('/\s+/', '', (string) $request->input('phone')) : null,
        ], fn ($v) => $v !== null));
        // What the setup asked for is changed later on, never taken away.
        $done = (array) $user?->setup_done;

        $data = $request->validate([
            'guests_see_profile' => ['sometimes', 'boolean'],
            'name' => [Rule::excludeIf($brand), 'sometimes', 'required', 'string', 'max:255'],
            'known_as' => [Rule::excludeIf($brand), 'sometimes', 'nullable', 'string', 'max:255'],
            'phone' => [Rule::excludeIf($brand), 'sometimes', in_array('phone', $done, true) ? 'required' : 'nullable', 'string', 'max:30', self::PHONE],
            'born_on' => [Rule::excludeIf($brand || in_array('birthday', $done, true)), 'sometimes', 'required', ...self::birthday()],
            'business_name' => [Rule::excludeIf(! $brand), 'sometimes', 'required', 'string', 'max:255'],
            'contact_name' => [Rule::excludeIf(! $brand), 'sometimes', in_array('contact', $done, true) ? 'required' : 'nullable', 'string', 'max:255'],
            'contact_phone' => [Rule::excludeIf(! $brand), 'sometimes', in_array('contact', $done, true) ? 'required' : 'nullable', 'string', 'max:30', self::PHONE],
            'own_name' => [Rule::excludeIf(! $brand), 'sometimes', 'required', 'string', 'max:120'],
        ], ['phone.regex' => 'Start with + and the country code.', 'contact_phone.regex' => 'Start with + and the country code.']);
        $login = Acting::login($request);
        if (isset($data['own_name']) && ! $login->is($user)) {
            $login->forceFill(['name' => trim($data['own_name'])])->save();
        }
        if (isset($data['guests_see_profile'])) {
            $user->guests_see_profile = (bool) $data['guests_see_profile'];
        }

        if ($brand && $user->brandProfile) {
            $user->brandProfile->fill(array_intersect_key($data, array_flip(['business_name', 'contact_name', 'contact_phone'])))->save();
            $user->name = $user->brandProfile->contact_name ?: $user->brandProfile->business_name;
        } else {
            if (isset($data['name'])) {
                $user->name = $data['name'];
            }
            if (array_key_exists('known_as', $data) && $user->influencerProfile) {
                $user->influencerProfile->update(['known_as' => $data['known_as'] ?: null]);
            }
            $user->influencerProfile?->forceFill(array_intersect_key($data, array_flip(['phone', 'born_on'])))->save();
        }
        $user->save();

        FollowerSync::afterResponse($user->influencerProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Upload a profile photo
     *
     * Any photo; it is centre-cropped to a 500×500 square.
     */
    public function photo(Request $request, ImageCropService $images): JsonResponse
    {
        $user = $request->user();
        $request->validate(['photo' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360']]);
        $profile = $user->account_type === 'brand' ? $user->brandProfile : $user->influencerProfile;
        abort_unless($profile, 422, 'This account has no profile.');

        $saved = $images->saveCentered($request->file('photo'), $user->account_type === 'brand' ? 'brands' : 'influencers', self::PROFILE_IMAGE_SIZE, self::PROFILE_IMAGE_SIZE);
        $profile->update(['profile_image' => $saved['path']]);
        if ($profile instanceof BrandProfile) {
            $profile->completeIfReady();
        }

        FollowerSync::afterResponse($user->influencerProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Replace social accounts (creators)
     *
     * The full list; handles are stored without a leading @.
     */
    public function socials(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'influencer' && $user->influencerProfile, 403);
        $request->merge(['socials' => collect((array) $request->input('socials'))->map(fn ($s) => is_array($s) ? ['username' => ltrim((string) ($s['username'] ?? ''), '@')] + $s : $s)->all()]);
        $data = $request->validate([
            // Who finished the setup keeps at least one.
            'socials' => in_array('socials', (array) $user?->setup_done, true) ? ['required', 'array', 'min:1', 'max:5'] : ['present', 'array', 'max:5'],
            'socials.*.platform' => ['required', 'string', Rule::in(self::PLATFORMS), 'distinct'],
            'socials.*.username' => ['required', 'string', 'max:255'],
        ]);

        $profile = $user->influencerProfile;
        // Handles only: the follower count is crawled (InfluencerSocial).
        $profile->syncSocials($data['socials']);

        FollowerSync::afterResponse($user->influencerProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Show that an account is mine (creators)
     *
     * Put `proof_code` (from GET /account) in the bio of that account, then
     * call this. We read its public page; the answer comes a little later in
     * GET /account: `proven`, or in `proof` why not (`missing`: the code isn't
     * there, `not_found`, `unavailable`: try later). The code can go again
     * once it worked. Twelve tries an hour.
     */
    public function prove(Request $request, AccountProof $proof, string $platform): JsonResponse
    {
        $profile = $request->user()->influencerProfile;
        abort_unless($profile, 403);
        $account = $profile->socials()->where('platform', $platform)->firstOrFail();
        if (! AccountProof::allowed($profile)) {
            return response()->json(['error' => ['code' => 'too_many_attempts', 'message' => 'Too many tries. Try again in an hour.']], 429);
        }
        $proof->start($account);

        return response()->json($this->payload($request->user()->fresh()));
    }

    /**
     * Replace niches (creators)
     *
     * What they create about: one to four of the club's niches.
     */
    public function niches(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'influencer' && $user->influencerProfile, 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.InfluencerProfile::MAX_NICHES],
            'ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
        ]);

        $profile = $user->influencerProfile;
        DB::transaction(function () use ($profile, $data) {
            $profile->niches()->delete();
            foreach ($data['ids'] as $id) {
                $profile->niches()->create(['content_niche_id' => $id]);
            }
        });

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Search cities (creators)
     *
     * The local city list (GeoNames), by name prefix, largest first.
     *
     * @return array{data: list<array{id: int, name: string, country: string|null}>}
     */
    public function searchCities(Request $request): array
    {
        abort_unless($request->user()->account_type === 'influencer', 403);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);

        return ['data' => Location::query()->where('name', 'ilike', addcslashes($q, '%_\\').'%')
            ->orderByDesc('population')->limit(10)->get(['id', 'name', 'country'])
            ->map(fn (Location $l) => ['id' => (int) $l->id, 'name' => (string) $l->name, 'country' => $l->country === null ? null : (string) $l->country])
            ->all()];
    }

    /**
     * Replace cities (creators)
     *
     * One to three cities, in order (the first is the home city used by
     * Discover when the device location is off).
     */
    public function cities(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'influencer' && $user->influencerProfile, 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_CITIES],
            'ids.*' => ['integer', 'distinct', 'exists:locations,id'],
        ]);

        $profile = $user->influencerProfile;
        DB::transaction(function () use ($profile, $data) {
            $profile->locations()->delete();
            foreach (array_values($data['ids']) as $i => $id) {
                $profile->locations()->create(['location_id' => $id, 'sort_order' => $i + 1]);
            }
        });

        FollowerSync::afterResponse($user->influencerProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Request an email change
     *
     * Sends a 6-digit code to the new address; confirm it with the verify call.
     */
    public function requestEmail(Request $request, EmailChangeService $emails): JsonResponse
    {
        $user = Acting::login($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)]]);
        if (strtolower($data['email']) === strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => 'That is already your email address.']);
        }
        $emails->requestChange($user, $data['email']);

        return response()->json(['pending_email' => $data['email']]);
    }

    /**
     * Confirm an email change
     */
    public function verifyEmail(Request $request, EmailChangeService $emails): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $emails->confirmChange(Acting::login($request), $data['code']);

        return response()->json($this->payload($request->user()->fresh()));
    }

    /**
     * Cancel my card (Leave)
     *
     * Confirmed with the `password`, or with a `code` from `POST
     * /auth/login-code` (who never chose a password has only that); an
     * optional `reason`. The account goes (live bookings are cancelled first,
     * so the other party is told); who held the card is kept for admin and
     * the number is never issued again. Signs out, unless the login has
     * another brand (`signed_in`). In a brand's team only whoever opened the
     * brand can do this (`only_main`).
     */
    public function destroy(Request $request, Leaving $leaving, LoginCodes $codes): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['required_without:password', 'nullable', 'string', 'size:6'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $login = $this->requireMain($request);
        SecurityController::confirmIsMember($login, $codes, $data['password'] ?? null, $data['code'] ?? null);

        // Whoever has another brand goes on with that one, signed in as they are.
        $goesOn = Acting::seats($login)->count() > 1;
        if (! $goesOn) {
            $this->signOutHere($request);
        }
        $leaving->cancel($user, $data['reason'] ?? null);

        return response()->json(['deleted' => true, 'signed_in' => $goesOn]);
    }

    /**
     * Pause membership (Leave)
     *
     * Not possible while bookings are open (`open_bookings`, listed by
     * GET /account/open-bookings); undecided requests end. Signs out everywhere
     * and sends nothing while paused; signing in again
     * reactivates. A card paused for a year is cancelled (a warning email
     * goes out a week before). In a brand's team only whoever opened the brand
     * can do this (`only_main`).
     */
    public function pause(Request $request, Leaving $leaving): JsonResponse
    {
        $this->requireMain($request);
        $leaving->pause($request->user());
        $this->signOutHere($request);

        return response()->json(['paused' => true]);
    }

    /**
     * Bookings to settle before pausing
     *
     * @return array{data: list<array{code: string, title: string, other: string, status: string, starts_at: string|null, any_time: bool}>}
     */
    public function openBookings(Request $request, Leaving $leaving): array
    {
        $brand = $request->user()->account_type === 'brand';

        return ['data' => $leaving->openBookings($request->user())->map(fn (Collaboration $c) => [
            'code' => (string) $c->code,
            'title' => (string) $c->offer->displayName(),
            'other' => (string) ($brand ? ($c->influencer->known_as ?: $c->influencer->user->name) : $c->brand->business_name),
            'status' => (string) $c->status->value,
            'starts_at' => $c->slot?->starts_at->toIso8601String(),
            'any_time' => (bool) $c->slot?->any_time,
        ])->values()->all()];
    }

    /** The membership itself is for whoever opened the brand to pause or end. */
    private function requireMain(Request $request): User
    {
        $acting = Acting::for($request->user());
        if (! $acting->isMain()) {
            throw TeamException::onlyMain((string) Team::main($acting->seat->brand)?->name);
        }

        return $acting->login;
    }

    private function signOutHere(Request $request): void
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        $creator = $user->influencerProfile;
        $brand = $user->brandProfile;
        $login = Acting::for($user)->login;
        $crawl = app(FollowerSync::class);

        return [
            'user' => new UserResource($user),
            /** Cancel my card asks for the password when there is one, else an emailed code. */
            'has_password' => (bool) $login->hasPassword(),
            /** Whether people who aren't signed in see the profile. */
            'guests_see_profile' => (bool) $user->guests_see_profile,
            /** Creators: only the member and our team see it. */
            'phone' => $creator?->phone,
            /** Until the first setup is done; after that only our team sees it. */
            'born_on' => in_array('birthday', (array) $user->setup_done, true) ? null : $creator?->born_on?->toDateString(),
            /** What a creator puts in an account's bio to show it is theirs (POST /account/socials/{platform}/proof). */
            'proof_code' => $creator ? (string) AccountProof::code((int) $creator->id) : null,
            'known_as' => $creator?->known_as,
            'bio' => $creator?->bio,
            'business_name' => $brand?->business_name,
            'contact_name' => $brand?->contact_name,
            'contact_phone' => $brand?->contact_phone,
            'socials' => $creator ? $creator->socials()->orderBy('id')->get()->map(fn ($s) => [
                'platform' => (string) $s->platform,
                'username' => (string) $s->username,
                'following_count' => (int) $s->following_count,
                // crawled: the count comes from the platform and cannot be typed.
                'crawled' => (bool) $crawl->isCrawled((string) $s->platform),
                'verified_at' => $s->verified_at?->toIso8601String(),
                /** Shown to be theirs, with the code in its bio. */
                'proven' => $s->proven_at !== null,
                /** The last check: checking, missing, not_found, unavailable, or null. */
                'proof' => AccountProof::status($s),
            ])->values()->all() : [],
            'platforms' => self::PLATFORMS,
            'cities' => $creator ? $creator->locations()->with('location')->orderBy('sort_order')->get()
                ->filter(fn ($l) => $l->location)->map(fn ($l) => [
                    'id' => (int) $l->location->id,
                    'name' => (string) $l->location->name,
                    'country' => $l->location->country === null ? null : (string) $l->location->country,
                ])->values()->all() : [],
            'max_cities' => self::MAX_CITIES,
            /** Every niche to choose from, and the ones this creator has. */
            'niches' => $creator ? ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => (string) $n->name])->values()->all() : [],
            'niche_ids' => $creator ? $creator->niches()->pluck('content_niche_id')->map(fn ($i) => (int) $i)->values()->all() : [],
            'max_niches' => InfluencerProfile::MAX_NICHES,
            'pending_email' => $login->pending_email ?? null,
            /** In a brand's team: the name of the person signed in, unless they are the brand's contact person (`contact_name`). */
            'own_name' => $brand && ! $login->is($user) ? (string) $login->name : null,
        ];
    }
}
