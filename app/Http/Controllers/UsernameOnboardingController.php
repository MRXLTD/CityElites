<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The literal first step of onboarding for BOTH account types — a
 * registered user gets a throwaway auto-generated placeholder username
 * (CreateNewUser::create()) purely to satisfy the NOT NULL/unique DB
 * constraint; this is where they choose the real one. Shared between
 * brand and influencer (one controller, not duplicated per account type)
 * since the only thing that differs is the next redirect target.
 */
class UsernameOnboardingController extends Controller
{
    public function edit(Request $request): View
    {
        return view('onboarding.username');
    }

    /**
     * Live availability check, same bare-JSON/short-circuit convention as
     * LocationController::search(). The `id !== $user->id` guard matters:
     * without it, a user who retypes their own current (placeholder)
     * username would see it reported as "taken".
     */
    public function check(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = strtolower(trim((string) $request->query('username', '')));

        if ($query === '' || ! preg_match('/^[a-z0-9-]+$/', $query)) {
            return response()->json(['available' => false]);
        }

        $available = ! in_array($query, User::reservedUsernames(), true)
            && ! User::where('username', $query)->where('id', '!=', $user->id)->exists();

        return response()->json(['available' => $available]);
    }

    /**
     * Exact same rule set as Admin\UserController's username edit/create
     * validation — reused verbatim rather than re-derived, so the two
     * never drift.
     */
    public function update(Request $request): RedirectResponse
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
        $user->username_selected_at = now();
        $user->save();

        return redirect()->route(
            $user->account_type === 'brand' ? 'brand.onboarding.location' : 'profile.complete'
        );
    }
}
