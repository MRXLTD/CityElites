<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AudienceSegment;
use App\Models\BrandLocation;
use App\Models\ContentNiche;
use App\Models\InfluencerLocation;
use App\Models\Location;
use App\Models\User;
use App\Services\ImageCropService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The first slice of /admin: full user management. Deliberately plain
 * server-rendered form posts + redirect-with-flash throughout, not the
 * AJAX+JSON convention the brand/influencer app uses — this environment
 * has no Turbo Drive (its own layout never loads that script), so there's
 * no SPA-like page-fade to avoid and no reason to add the complexity back.
 * (The one exception is locationSearch() below, a small JSON endpoint for
 * the influencer-locations picker's live-typeahead — plain markup can't do
 * that without a round trip per keystroke.)
 */
class UserController extends Controller
{
    private const PER_PAGE = 25;

    private const PROFILE_IMAGE_SIZE = 500;

    public function __construct(
        private readonly ImageCropService $imageCropService
    ) {
    }

    public function index(Request $request): View
    {
        $validTypes = ['all', 'brand', 'influencer', 'admin'];
        $type = $request->query('type', 'all');
        $type = in_array($type, $validTypes, true) ? $type : 'all';

        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($type !== 'all', fn ($query) => $query->where('account_type', $type))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('username', 'ilike', $like);
                });
            })
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'type' => $type,
            'search' => $search,
        ]);
    }

    public function edit(User $user): View
    {
        $user->loadMissing([
            'brandProfile.locations',
            'influencerProfile.locations.location',
            'influencerProfile.socials',
            'influencerProfile.niches',
            'influencerProfile.audiences',
        ]);

        return view('admin.users.edit', [
            'editedUser' => $user,
            'niches' => ContentNiche::orderBy('sort_order')->get(),
            'audienceSegments' => AudienceSegment::orderBy('sort_order')->get(),
            'selectedNicheIds' => $user->influencerProfile?->niches->pluck('content_niche_id')->all() ?? [],
            'selectedAudienceIds' => $user->influencerProfile?->audiences->pluck('audience_segment_id')->all() ?? [],
            // The member as the app shows them: standing (figures here, words in the app), tier, recent notifications.
            'standing' => $user->influencerProfile ? \App\Domain\Collaboration\Reputation::forCreator($user->influencerProfile) : ($user->brandProfile ? \App\Domain\Collaboration\Reputation::forBrand($user->brandProfile) : null),
            'tier' => $user->influencerProfile ? app(\App\Domain\Collaboration\TierResolver::class)->tierFor($user->influencerProfile) : null,
            'notifications' => $user->appNotifications()->latest('id')->limit(15)->get(),
        ]);
    }

    /** The creator's Member card look (as in their Card Settings). */
    public function updateCard(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->account_type === 'influencer', 404);
        $data = $request->validate([
            'card_finish' => ['required', Rule::in(User::CARD_FINISHES)],
            'card_shimmer' => ['required', Rule::in(User::CARD_SHIMMERS)],
        ]);
        $user->forceFill($data)->save();

        return back()->with('admin_success', 'Member card updated.');
    }

    /**
     * account_type itself is never in the validated/updated set — it's
     * not client-submitted at all. A user's type is tied to which
     * profile row exists for them (BrandProfile vs InfluencerProfile);
     * changing it wouldn't create/migrate that row, so it stays out of
     * scope for this admin tool entirely, not just unvalidated.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $rules = [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'username' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('users', 'username')->ignore($user->id),
                Rule::notIn(User::reservedUsernames()),
            ],
            // Optional for every account type, not just admin rows — a
            // real, useful admin capability (e.g. a locked-out user), not
            // scoped down to just admin-managing-admin.
            'password' => ['nullable', 'string', 'min:8'],
        ];

        // A brand account has no dedicated "Name" field at all (see
        // CLAUDE.md's "Brand identity: business name + contact name, no
        // separate personal name") — edit.blade.php doesn't even render
        // the input for one, so it's excluded from validation entirely
        // here rather than left nullable-and-unused.
        if ($user->account_type !== 'brand') {
            $rules['name'] = ['required', 'string', 'max:255'];
        }

        if ($user->account_type === 'brand') {
            $rules['business_name'] = ['required', 'string', 'max:255'];
            $rules['contact_name'] = ['nullable', 'string', 'max:255'];
            $rules['contact_phone'] = ['nullable', 'string', 'max:30'];
        }

        if ($user->account_type === 'influencer') {
            $rules['known_as'] = ['nullable', 'string', 'max:255'];
            $rules['bio'] = ['nullable', 'string', 'max:1000'];
            $rules['phone'] = ['nullable', 'string', 'max:30'];
        }

        $validated = $request->validate($rules);

        // users.name still exists as a NOT NULL DB column for a brand,
        // but it's an internal placeholder only — kept in sync with
        // contact_name (falling back to business_name while no contact
        // name has been entered) rather than taken from a submitted
        // 'name' field, same convention as
        // AccountSettingsController::updateProfile().
        $user->name = $user->account_type === 'brand'
            ? ($validated['contact_name'] ?: $validated['business_name'])
            : $validated['name'];
        $user->email = $validated['email'];
        $user->username = strtolower($validated['username']);

        if (! empty($validated['password'])) {
            // password casts as 'hashed' on User — plain assignment
            // hashes it automatically on save(), no Hash::make() needed.
            $user->password = $validated['password'];
        }

        $user->save();

        if ($user->account_type === 'brand' && $user->brandProfile) {
            $user->brandProfile->update([
                'business_name' => $validated['business_name'],
                'contact_name' => $validated['contact_name'] ?? null,
                'contact_phone' => $validated['contact_phone'] ?? null,
            ]);
        }

        if ($user->account_type === 'influencer' && $user->influencerProfile) {
            $user->influencerProfile->update([
                'known_as' => $validated['known_as'] ?? null,
                'bio' => $validated['bio'] ?? null,
                'phone' => $validated['phone'] ?? null,
            ]);
        }

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Account updated.');
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, "You can't suspend your own account.");

        $user->suspended_at = $user->isSuspended() ? null : now();
        $user->save();

        return redirect()->route('admin.users.edit', $user)->with(
            'admin_success',
            $user->isSuspended() ? 'Account suspended.' : 'Account unsuspended.'
        );
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, "You can't delete your own account.");

        if ($user->account_type === 'admin' && User::where('account_type', 'admin')->count() <= 1) {
            abort(422, 'At least one admin account must remain.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('admin_success', 'Account deleted.');
    }

    /**
     * The only account type this creates is admin — brand/influencer
     * accounts only ever come from the public registration flow
     * (CreateNewUser), which already has its own onboarding/profile-row
     * setup this endpoint has no reason to duplicate.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('users', 'username'),
                Rule::notIn(User::reservedUsernames()),
            ],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $admin = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => strtolower($validated['username']),
            'password' => $validated['password'],
            'account_type' => 'admin',
        ]);

        // account_status is deliberately excluded from mass assignment
        // (see EmailVerificationService::verify() — the one real path
        // that's normally allowed to set it) — an admin-created admin
        // account skips that verification flow entirely, so it's set
        // directly here instead.
        $admin->account_status = 1;
        $admin->save();

        return redirect()->route('admin.users.edit', $admin)->with('admin_success', 'Admin account created.');
    }

    /**
     * Auto-centered crop (see ImageCropService) rather than the brand/
     * influencer app's interactive cropper — this environment has no
     * AppKit JS to host one, and it's an admin convenience upload, not a
     * user-facing polish point.
     */
    public function uploadAvatar(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->account_type, ['brand', 'influencer'], true), 422, 'This account type has no profile picture.');

        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
        ]);

        $subdir = $user->account_type === 'brand' ? 'brands' : 'influencers';

        $result = $this->imageCropService->saveCentered(
            $validated['avatar'],
            $subdir,
            self::PROFILE_IMAGE_SIZE,
            self::PROFILE_IMAGE_SIZE
        );

        if ($user->account_type === 'brand') {
            $user->brandProfile?->update(['profile_image' => $result['path']]);
        } else {
            $user->influencerProfile?->update(['profile_image' => $result['path']]);
        }

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Profile picture updated.');
    }

    /**
     * Manual coordinate entry rather than a live LocationIQ search — kept
     * out of scope for this admin tool (see the accompanying plan's own
     * note on this tradeoff); an admin editing a brand's locations is
     * expected to already have or look up the coordinates.
     */
    public function storeBrandLocation(Request $request, User $user): RedirectResponse
    {
        $profile = $user->brandProfile;

        abort_unless($profile, 404);

        if ($profile->locations()->count() >= \App\Models\BrandProfile::MAX_LOCATIONS) {
            return redirect()->route('admin.users.edit', $user)->withErrors(
                'A brand can have up to '.\App\Models\BrandProfile::MAX_LOCATIONS.' locations.'
            );
        }

        $validated = $request->validate([
            'formatted_address' => ['required', 'string', 'max:500'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'admin_area' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:2'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $profile->locations()->create([
            ...$validated,
            'provider' => 'locationiq',
        ]);

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location added.');
    }

    public function destroyBrandLocation(User $user, BrandLocation $brandLocation): RedirectResponse
    {
        abort_unless($brandLocation->brand_profile_id === $user->brandProfile?->id, 403);

        if ($user->brandProfile->locations()->count() <= 1) {
            return redirect()->route('admin.users.edit', $user)->withErrors('A brand needs at least one location.');
        }

        if ($brandLocation->isInUse()) {
            return redirect()->route('admin.users.edit', $user)->withErrors(
                'This location is used by an offer or application and can\'t be removed.'
            );
        }

        $brandLocation->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location removed.');
    }

    /**
     * Own admin-scoped copy of LocationController::search() — the shared
     * GET /locations/search endpoint can't be reused directly here:
     * EnsureAdminConfinement redirects any admin request outside
     * /admin/* (including this one) straight back to /admin before it
     * would ever reach that controller.
     */
    public function locationSearch(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $locations = Location::where('name', 'ilike', $query.'%')
            ->orderByDesc('population')
            ->limit(10)
            ->get(['id', 'name', 'country']);

        return response()->json($locations);
    }

    public function storeInfluencerLocation(Request $request, User $user): RedirectResponse
    {
        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        if ($profile->locations()->count() >= 3) {
            return redirect()->route('admin.users.edit', $user)->withErrors('An influencer can have up to 3 locations.');
        }

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:locations,id'],
        ]);

        if ($profile->locations()->where('location_id', $validated['location_id'])->exists()) {
            return redirect()->route('admin.users.edit', $user)->withErrors('That location is already added.');
        }

        $nextOrder = ($profile->locations()->max('sort_order') ?? 0) + 1;

        $profile->locations()->create([
            'location_id' => $validated['location_id'],
            'sort_order' => $nextOrder,
        ]);

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location added.');
    }

    public function destroyInfluencerLocation(User $user, InfluencerLocation $influencerLocation): RedirectResponse
    {
        abort_unless($influencerLocation->influencer_profile_id === $user->influencerProfile?->id, 403);

        $influencerLocation->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location removed.');
    }

    public function updateSocials(Request $request, User $user): RedirectResponse
    {
        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        if (is_array($request->input('socials'))) {
            $request->merge([
                'socials' => collect($request->input('socials'))
                    ->map(function ($social) {
                        if (isset($social['username'])) {
                            $social['username'] = ltrim($social['username'], '@');
                        }

                        return $social;
                    })
                    ->all(),
            ]);
        }

        $validated = $request->validate([
            'socials' => ['present', 'array'],
            'socials.*.platform' => ['required', 'string', 'in:instagram,tiktok,youtube,facebook,x'],
            'socials.*.username' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($profile, $validated) {
            $profile->socials()->delete();

            // Handles only, admins included: the follower count is crawled.
            foreach ($validated['socials'] as $social) {
                $profile->socials()->create(['platform' => $social['platform'], 'username' => $social['username']]);
            }
        });

        \App\Domain\Social\FollowerSync::afterResponse($profile->id);

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Social accounts updated.');
    }

    public function updateContent(Request $request, User $user): RedirectResponse
    {
        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'niches' => ['present', 'array', 'max:6'],
            'niches.*' => ['integer', 'exists:content_niches,id'],
            'audiences' => ['present', 'array'],
            'audiences.*' => ['integer', 'exists:audience_segments,id'],
        ]);

        DB::transaction(function () use ($profile, $validated) {
            $profile->niches()->delete();

            foreach ($validated['niches'] as $nicheId) {
                $profile->niches()->create(['content_niche_id' => $nicheId]);
            }

            $profile->audiences()->delete();

            foreach ($validated['audiences'] as $audienceId) {
                $profile->audiences()->create(['audience_segment_id' => $audienceId]);
            }
        });

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Content preferences updated.');
    }
}
