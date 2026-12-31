<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Identity\ConfirmCodes;
use App\Domain\Identity\Languages;
use App\Domain\Identity\ProfilePhotos;
use App\Domain\Identity\TakenContacts;
use App\Domain\Membership\Leaving;
use App\Domain\Membership\Setup;
use App\Domain\Membership\Username;
use App\Domain\Social\FollowerSync;
use App\Domain\Social\TakenHandles;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ProfilePhotoInput;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerProfile;
use App\Models\Location;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Services\EmailChangeService;
use App\Services\ImageCropService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Account Settings for the v2 app: the same rules as the original
 * /account page (AccountSettingsController), as JSON.
 */
class AccountController extends Controller
{
    /** One city, their home (user decision 2026-12-30). */
    private const MAX_CITIES = 1;

    public const PLATFORMS = ['instagram', 'tiktok', 'youtube', 'facebook', 'x'];

    public const PHONE = 'regex:/^\+[1-9][0-9().-]{6,28}$/';

    /** A date of birth: a real one, of somebody old enough. @return list<mixed> */
    public static function birthday(): array
    {
        return ['date_format:Y-m-d', 'after:1900-01-01', function (string $attribute, mixed $value, \Closure $fail) {
            if (strtotime((string) $value) !== false && ! Setup::isOldEnough((string) $value)) {
                $fail(Setup::tooYoung());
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
     * `contact_name`). Both: `guests_see_profile`, and they choose their `username` in the first setup; once
     * that is done it stays (only an admin changes it), and one sent is ignored.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $brand = $user?->account_type === 'brand';
        $request->merge(array_filter([
            'contact_phone' => $request->has('contact_phone') ? preg_replace('/\s+/', '', (string) $request->input('contact_phone')) : null,
            'phone' => $request->has('phone') ? preg_replace('/\s+/', '', (string) $request->input('phone')) : null,
            'username' => $request->has('username') ? Username::clean((string) $request->input('username')) : null,
        ], fn ($v) => $v !== null));
        // What the setup asked for is changed later on, never taken away.
        $done = (array) $user?->setup_done;

        $data = $request->validate([
            'name' => [Rule::excludeIf($brand), 'sometimes', 'required', 'string', 'max:255'],
            'known_as' => [Rule::excludeIf($brand), 'sometimes', 'nullable', 'string', 'max:255'],
            'phone' => [Rule::excludeIf($brand), 'sometimes', in_array('phone', $done, true) ? 'required' : 'nullable', 'string', 'max:30', self::PHONE, self::freePhone($user)],
            'born_on' => [Rule::excludeIf($brand || in_array('birthday', $done, true)), 'sometimes', 'required', ...self::birthday()],
            'business_name' => [Rule::excludeIf(! $brand), 'sometimes', 'required', 'string', 'max:255'],
            'contact_name' => [Rule::excludeIf(! $brand), 'sometimes', in_array('contact', $done, true) ? 'required' : 'nullable', 'string', 'max:255'],
            'contact_phone' => [Rule::excludeIf(! $brand), 'sometimes', in_array('contact', $done, true) ? 'required' : 'nullable', 'string', 'max:30', self::PHONE, self::freePhone($user)],
            'own_name' => [Rule::excludeIf(! $brand), 'sometimes', 'required', 'string', 'max:120'],
            'guests_see_profile' => ['sometimes', 'boolean'],
            // Theirs to choose until the first setup is done.
            'username' => [Rule::excludeIf(! Username::isOpen($user)), 'sometimes', 'required', 'string', Username::rule($user)],
        ], ['phone.regex' => w('Start with + and the country code.'), 'contact_phone.regex' => w('Start with + and the country code.')]);
        if (isset($data['username'])) {
            $user->username = $data['username'];
        }
        $login = Acting::login($request);
        // Of a brand's staff only their own name is theirs to change.
        if (! Acting::for($user)->isManager()) {
            $data = array_intersect_key($data, ['own_name' => true]);
        }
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
        FollowerSync::afterBrandResponse($user->brandProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Check a username
     *
     * While they choose one in the first setup (`username_open` in GET /account):
     * how it would be written, and what is wrong with it, or null when it is free.
     *
     * @return array{username: string, problem: string|null}
     */
    public function username(Request $request): array
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:255']]);
        $username = Username::clean($data['q']);

        return ['username' => $username, 'problem' => Username::problem($request->user(), $username)];
    }

    /**
     * Upload the main profile photo
     *
     * Any photo; it is centre-cropped to a square, kept at 500×500 and, for the
     * top of the profile, at up to 1200×1200. It takes the place of the main one.
     * Framed in the app, the whole picture comes along as `original` with the
     * part that is shown (`frame`, each number 0 to 1), so that it can be framed again.
     */
    public function photo(ProfilePhotoInput $request, ProfilePhotos $photos): JsonResponse
    {
        $photos->setMain($this->withProfile($request), $request->file('photo'), $request->file('original'), $request->frame());

        return $this->photosChanged($request);
    }

    /**
     * Add a profile photo
     *
     * Up to five (`max_photos`); as `POST /account/photo`, which only ever changes the main one.
     */
    public function addPhoto(ProfilePhotoInput $request, ProfilePhotos $photos): JsonResponse
    {
        $photos->add($this->withProfile($request), $request->file('photo'), $request->file('original'), $request->frame());

        return $this->photosChanged($request);
    }

    /**
     * Change a profile photo
     *
     * Another picture in its place; or, with `reframed`, another part of the
     * same one: the picture behind it stays.
     */
    public function changePhoto(ProfilePhotoInput $request, int $photo, ProfilePhotos $photos): JsonResponse
    {
        $old = $this->own($request, $photo);
        $photos->replace($request->user(), $old, $request->file('photo'), $request->file('original'), $request->frame(), $request->boolean('reframed'));

        return $this->photosChanged($request);
    }

    /**
     * Make a photo the main one
     *
     * It comes first and is the one shown everywhere else.
     */
    public function mainPhoto(Request $request, int $photo, ProfilePhotos $photos): JsonResponse
    {
        $photos->makeMain($request->user(), $this->own($request, $photo));

        return $this->photosChanged($request);
    }

    /**
     * Put the profile photos in another order
     *
     * `ids`: every photo of theirs, the main one first.
     */
    public function orderPhotos(Request $request, ProfilePhotos $photos): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:'.ProfilePhotos::MAX], 'ids.*' => ['required', 'integer', 'distinct']]);
        $photos->order($request->user(), array_map('intval', $data['ids']));

        return $this->photosChanged($request);
    }

    /**
     * Remove a profile photo
     *
     * The next one becomes the main photo when it was that one. The only photo stays (422).
     */
    public function removePhoto(Request $request, int $photo, ProfilePhotos $photos): JsonResponse
    {
        $photos->remove($request->user(), $this->own($request, $photo));

        return $this->photosChanged($request);
    }

    /**
     * The whole picture behind a photo
     *
     * For framing it again; the photo itself where there is no more. Only for its
     * member. `frame` in the account's `photos` is the part that is shown.
     */
    public function originalPhoto(Request $request, int $photo): BinaryFileResponse
    {
        $p = $this->own($request, $photo);
        $file = $p->whole !== null && Storage::disk('local')->exists($p->whole)
            ? Storage::disk('local')->path($p->whole)
            : Storage::disk('public')->path(Str::after((string) ImageCropService::largest($p->path), 'storage/'));
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function withProfile(Request $request): User
    {
        abort_unless(ProfilePhotos::profile($request->user()) !== null, 422, w('This account has no profile.'));

        return $request->user();
    }

    private function own(Request $request, int $id): ProfilePhoto
    {
        return ProfilePhoto::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function photosChanged(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();
        FollowerSync::afterResponse($user->influencerProfile?->id);
        FollowerSync::afterBrandResponse($user->brandProfile?->id);

        return response()->json($this->payload($user));
    }

    /**
     * Check social accounts
     *
     * While they type: which of them belong to another approved member already, and what to say.
     *
     * @return array{problems: list<array{platform: string, message: string}>}
     */
    public function checkSocials(Request $request): array
    {
        $data = $request->validate([
            'socials' => ['present', 'array', 'max:5'],
            'socials.*.platform' => ['required', 'string', Rule::in(self::PLATFORMS), 'distinct'],
            'socials.*.username' => ['required', 'string', 'max:255'],
        ]);
        $wrong = TakenHandles::problems($request->user(), $data['socials']);

        return ['problems' => array_map(fn (string $platform) => ['platform' => $platform, 'message' => $wrong[$platform]], array_keys($wrong))];
    }

    /**
     * Replace social accounts
     *
     * The full list; handles are stored without a leading @. A creator keeps at
     * least one. Followers are counted, for brands too. One that another approved member
     * has is refused (`POST /account/socials/check` says so while they type).
     */
    public function socials(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = ProfilePhotos::profile($user);
        abort_unless($profile !== null, 403);
        $request->merge(['socials' => collect((array) $request->input('socials'))->map(fn ($s) => is_array($s) ? ['username' => ltrim((string) ($s['username'] ?? ''), '@')] + $s : $s)->all()]);
        $data = $request->validate([
            // Who finished the setup keeps at least one.
            'socials' => in_array('socials', (array) $user?->setup_done, true) ? ['required', 'array', 'min:1', 'max:5'] : ['present', 'array', 'max:5'],
            'socials.*.platform' => ['required', 'string', Rule::in(self::PLATFORMS), 'distinct'],
            'socials.*.username' => ['required', 'string', 'max:255'],
        ]);

        TakenHandles::refuse($user, $data['socials']);
        // Handles only: the follower count is crawled (InfluencerSocial).
        $profile->syncSocials($data['socials']);

        FollowerSync::afterResponse($user->influencerProfile?->id);
        FollowerSync::afterBrandResponse($user->brandProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Replace niches
     *
     * What a creator creates about: one to four of the club's niches. What a
     * brand is about: up to four, or none.
     */
    public function niches(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = ProfilePhotos::profile($user);
        abort_unless($profile !== null, 403);
        $data = $request->validate([
            'ids' => $profile instanceof BrandProfile ? ['present', 'array', 'max:'.BrandProfile::MAX_NICHES] : ['required', 'array', 'min:1', 'max:'.InfluencerProfile::MAX_NICHES],
            'ids.*' => ['integer', 'distinct', 'exists:content_niches,id'],
        ]);

        DB::transaction(function () use ($profile, $data) {
            $profile->niches()->delete();
            foreach ($data['ids'] as $id) {
                $profile->niches()->create(['content_niche_id' => $id]);
            }
        });

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Replace languages (creators)
     *
     * The languages they make content in, by code (`languages` in GET /account
     * has every one to choose from), the first one first.
     */
    public function languages(Request $request): JsonResponse
    {
        $profile = $request->user()->influencerProfile;
        abort_unless($profile !== null, 403);
        $data = $request->validate([
            'codes' => ['required', 'array', 'min:1', 'max:'.Languages::MAX],
            'codes.*' => ['string', 'distinct', Rule::in(array_keys(Languages::NAMES))],
        ]);
        $profile->forceFill(['languages' => array_values($data['codes'])])->save();

        return response()->json($this->payload($request->user()->fresh()));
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

        return ['data' => Location::startingWith($q)];
    }

    /**
     * Change their city (creators)
     *
     * `ids` holds one city: their home, used by Discover when the device
     * location is off. (Up to three before 0.19.0.)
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
        FollowerSync::afterBrandResponse($user->brandProfile?->id);

        return response()->json($this->payload($user->fresh()));
    }

    /**
     * Check an email address or a phone number
     *
     * While they type one in the first setup or in Your profile: what is wrong with it, or null
     * when it can be theirs. Saving refuses the same.
     *
     * @return array{email: string|null, phone: string|null}
     */
    public function checkContact(Request $request): array
    {
        $data = $request->validate(['email' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40']]);

        return [
            'email' => filled($data['email'] ?? null) ? TakenContacts::email(Acting::login($request), $data['email']) : null,
            'phone' => filled($data['phone'] ?? null) ? TakenContacts::phone($request->user(), $data['phone']) : null,
        ];
    }

    private static function freePhone(User $user): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($user) {
            if (is_string($value) && $problem = TakenContacts::phone($user, $value)) {
                $fail($problem);
            }
        };
    }

    /**
     * Request an email change
     *
     * Sends a 6-digit code to the new address; confirm it with the verify call.
     */
    public function requestEmail(Request $request, EmailChangeService $emails): JsonResponse
    {
        $user = Acting::login($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        if ($problem = TakenContacts::email($user, $data['email'])) {
            throw ValidationException::withMessages(['email' => $problem]);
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
     * /account/confirm-code` (who never chose a password has only that); an
     * optional `reason`. The account goes (live bookings are cancelled first,
     * so the other party is told); who held the card is kept for admin and
     * the number is never issued again. Signs out, unless the login has
     * another brand (`signed_in`). In a brand's team only whoever opened the
     * brand can do this (`only_main`).
     */
    public function destroy(Request $request, Leaving $leaving, ConfirmCodes $codes): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['required_without:password', 'nullable', 'string', 'size:6'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $login = $this->requireMain($request);
        SecurityController::confirmIsMember($login, $codes->to('leave'), $data['password'] ?? null, $data['code'] ?? null);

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

        return [
            'user' => new UserResource($user),
            /** Cancel my card asks for the password when there is one, else an emailed code. */
            'has_password' => (bool) $login->hasPassword(),
            /** They choose their username once, in the first setup. */
            'username_open' => Username::isOpen($user),
            /** Public profile: whether visitors who aren't signed in see it; members and brands always do. */
            'guests_see_profile' => (bool) $user->guests_see_profile,
            /** Up to `max_photos`, the main one first. */
            'photos' => self::photos($creator ?? $brand),
            'max_photos' => ProfilePhotos::MAX,
            /** Creators: only the member and our team see it. */
            'phone' => $creator?->phone,
            /** Until the first setup is done; after that only our team sees it. */
            'born_on' => in_array('birthday', (array) $user->setup_done, true) ? null : $creator?->born_on?->toDateString(),
            'known_as' => $creator?->known_as,
            'business_name' => $brand?->business_name,
            'contact_name' => $brand?->contact_name,
            'contact_phone' => $brand?->contact_phone,
            /** crawled: the count comes from the platform and cannot be typed; a brand's are not counted. */
            'socials' => $this->handles($creator ?? $brand),
            'platforms' => self::PLATFORMS,
            'cities' => $creator ? $creator->locations()->with('location')->orderBy('sort_order')->get()
                ->filter(fn ($l) => $l->location)->map(fn ($l) => [
                    'id' => (int) $l->location->id,
                    'name' => (string) $l->location->name,
                    'country' => $l->location->country === null ? null : (string) $l->location->country,
                ])->values()->all() : [],
            'max_cities' => self::MAX_CITIES,
            /** Every niche to choose from, and the ones this member has (a brand may have none). */
            'niches' => ContentNiche::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($n) => ['id' => (int) $n->id, 'name' => $n->label()])->values()->all(),
            /** @var list<int> */
            'niche_ids' => ($creator ?? $brand)?->niches()->orderBy('id')->pluck('content_niche_id')->map(fn ($i) => (int) $i)->values()->all() ?? [],
            'max_niches' => InfluencerProfile::MAX_NICHES,
            /**
             * Creators: every language to choose from, and those they make content in.
             *
             * @var list<array{code: string, name: string}>
             */
            'languages' => $creator ? Languages::choices() : [],
            /** @var list<string> */
            'language_codes' => Languages::of($creator),
            'max_languages' => Languages::MAX,
            'pending_email' => $login->pending_email ?? null,
            /** In a brand's team: the name of the person signed in, unless they are the brand's contact person (`contact_name`). */
            'own_name' => $brand && ! $login->is($user) ? (string) $login->name : null,
        ];
    }

    /**
     * `frame`: the part of the whole picture that is shown, each number 0 to 1; null: there is no more than the photo.
     *
     * @return list<array{id: int, main: bool, image_url: string, photo_url: string, frame: array{x: float, y: float, width: float, height: float}|null}>
     */
    private static function photos(InfluencerProfile|BrandProfile|null $profile): array
    {
        return $profile === null ? [] : $profile->photos()->values()->map(fn (ProfilePhoto $p, int $i) => [
            'id' => (int) $p->id,
            'main' => $i === 0,
            'image_url' => $p->url(),
            'photo_url' => $p->largeUrl(),
            'frame' => $p->frame === null ? null : ['x' => (float) $p->frame['x'], 'y' => (float) $p->frame['y'], 'width' => (float) $p->frame['width'], 'height' => (float) $p->frame['height']],
        ])->all();
    }

    /** @return list<array{platform: string, username: string, following_count: int, crawled: bool, verified_at: string|null}> */
    private function handles(InfluencerProfile|BrandProfile|null $profile): array
    {
        $crawl = app(FollowerSync::class);
        $handles = [];
        if ($profile instanceof BrandProfile) {
            foreach (FollowerSync::counts($profile->socials ?? []) as $s) {
                $handles[] = ['platform' => $s['platform'], 'username' => $s['username'], 'following_count' => (int) $s['followers'], 'crawled' => $s['followers'] !== null, 'verified_at' => null];
            }

            return $handles;
        }
        foreach ($profile?->socials()->orderBy('id')->get() ?? [] as $s) {
            $handles[] = [
                'platform' => (string) $s->platform,
                'username' => (string) $s->username,
                'following_count' => (int) $s->following_count,
                'crawled' => (bool) $crawl->isCrawled((string) $s->platform),
                'verified_at' => $s->verified_at?->toIso8601String(),
            ];
        }

        return $handles;
    }
}
