<?php

namespace App\Http\Controllers;

use App\Models\BrandProfile;
use App\Models\User;
use App\Services\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Account Settings (/account) — the ongoing, post-onboarding counterpart
 * to BrandOnboardingController: same profile-picture/locations endpoints
 * (reused directly, not duplicated — they already work for an
 * already-completed profile since neither checks profile_completed_at),
 * plus fields onboarding never touched at all: name, business_name, and
 * email (via EmailChangeService's dismissable request/verify/cancel
 * flow — see that class's docblock for why it's a separate mechanism
 * from the account-verification gate's own OTP).
 */
class AccountSettingsController extends Controller
{
    public function __construct(
        protected EmailChangeService $emailChangeService
    ) {
    }

    public function edit(Request $request): View
    {
        $user = $request->user();

        $brandProfile = $user->account_type === 'brand' ? $user->brandProfile : null;
        $influencerProfile = $user->account_type === 'influencer' ? $user->influencerProfile : null;

        return view('account.settings', [
            'user' => $user,
            'brandProfile' => $brandProfile,
            'locations' => $brandProfile?->locations()->orderBy('id')->get() ?? collect(),
            'maxLocations' => BrandProfile::MAX_LOCATIONS,
            'influencerProfile' => $influencerProfile,
            'socialAccounts' => $influencerProfile?->socials()->orderBy('platform')->get() ?? collect(),
            'influencerLocations' => $influencerProfile?->locations()->with('location')->orderBy('sort_order')->get() ?? collect(),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        // A brand account has no dedicated "Name" input at all (see
        // CLAUDE.md's "Brand identity: business name + contact name, no
        // separate personal name") — users.name still exists as a
        // NOT NULL DB column, but for a brand it's an internal
        // placeholder only, synced below from contact_name (falling
        // back to business_name while no contact name has been entered
        // yet), never taken from client input.
        $validated = $request->validate([
            'name' => [Rule::requiredIf($user->account_type !== 'brand'), 'nullable', 'string', 'max:255'],
            'business_name' => [Rule::requiredIf($user->account_type === 'brand'), 'nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+[1-9][0-9().-]{6,28}$/'],
        ]);

        if ($user->account_type === 'brand' && $user->brandProfile) {
            $user->brandProfile->update([
                'business_name' => $validated['business_name'],
                'contact_name' => $validated['contact_name'] ?? null,
                'contact_phone' => $validated['contact_phone'] ?? null,
            ]);

            $user->update(['name' => $validated['contact_name'] ?: $validated['business_name']]);
        } else {
            $user->update(['name' => $validated['name']]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your details have been updated.',
        ]);
    }

    /**
     * Same rule set as UsernameOnboardingController::update() (which
     * still owns the one-time onboarding choice itself) — reused
     * verbatim so the two never drift. The live-availability check is
     * shared too: UsernameOnboardingController::check() already excludes
     * the current user's own row via `where('id', '!=', $user->id)`,
     * which is exactly what an edit needs as well, so this form calls
     * that same `onboarding.username.check` route directly rather than
     * duplicating it here.
     */
    public function updateUsername(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'username' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('users', 'username')->ignore($user->id),
                Rule::notIn(User::reservedUsernames()),
            ],
        ]);

        $user->username = strtolower($validated['username']);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Your username has been updated.',
            'username' => $user->username,
        ]);
    }

    /**
     * Reuses InfluencerOnboardingController::updateSocials()'s own
     * validation shape exactly (strip a leading @, platform/username/
     * following_count) — same "one definition, not two that can drift"
     * reasoning as everywhere else in this app that shares a mechanism
     * between onboarding and ongoing settings.
     */
    public function updateSocials(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->account_type === 'influencer', 403);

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
            'socials.*.following_count' => ['required', 'integer', 'min:0'],
        ]);

        $profile->socials()->delete();

        foreach ($validated['socials'] as $social) {
            $profile->socials()->create([
                'platform' => $social['platform'],
                'username' => $social['username'],
                'following_count' => $social['following_count'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your social accounts have been updated.',
        ]);
    }

    /**
     * Reuses InfluencerOnboardingController::updateAboutYou()'s own
     * locations validation shape (same GeoNames-backed `locations` table,
     * same 1-3 cap, same bulk delete-and-recreate-with-sort_order
     * approach) — split out as its own endpoint here rather than bundled
     * with name/phone like onboarding does, since Account Settings saves
     * each section independently.
     */
    public function updateLocations(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->account_type === 'influencer', 403);

        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'locations' => ['required', 'array', 'min:1', 'max:3'],
            'locations.*.id' => ['required', 'integer', 'exists:locations,id'],
        ]);

        $profile->locations()->delete();

        foreach ($validated['locations'] as $index => $location) {
            $profile->locations()->create([
                'location_id' => $location['id'],
                'sort_order' => $index + 1,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your cities have been updated.',
        ]);
    }

    /**
     * Danger zone — requires re-entering the current password (never
     * trust a same-session "are you sure?" confirm alone for something
     * this destructive) before actually deleting anything. Every child
     * row (brand/influencer profile, campaigns, offers, applications,
     * conversations/messages, locations, OTP rows, ...) cascades via its
     * own FK's cascadeOnDelete — verified live via Tinker against a
     * fully-populated brand AND influencer account before shipping this,
     * rather than assuming the schema's own constraints line up.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->delete();

        return response()->json([
            'success' => true,
            'redirect' => route('home'),
        ]);
    }

    public function requestEmailChange(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                Rule::unique('users', 'pending_email')->ignore($user->id),
            ],
        ]);

        if ($validated['email'] === $user->email) {
            return response()->json([
                'message' => 'That\'s already your current email address.',
            ], 422);
        }

        try {
            $this->emailChangeService->requestChange($user, $validated['email']);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'We sent a 4-digit code to '.$validated['email'].'. Enter it below to confirm the change.',
            'pending_email' => $validated['email'],
        ]);
    }

    public function verifyEmailChange(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'digits:4'],
        ]);

        try {
            $this->emailChangeService->confirmChange($user, $validated['code']);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your email address has been updated.',
            'email' => $user->fresh()->email,
        ]);
    }

    public function cancelEmailChange(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->emailChangeService->cancelChange($user);

        return response()->json(['success' => true]);
    }
}
