<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The first slice of /admin: full user management. Deliberately plain
 * server-rendered form posts + redirect-with-flash throughout, not the
 * AJAX+JSON convention the brand/influencer app uses — this environment
 * has no Turbo Drive (its own layout never loads that script), so there's
 * no SPA-like page-fade to avoid and no reason to add the complexity back.
 */
class UserController extends Controller
{
    private const PER_PAGE = 25;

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
        $user->loadMissing(['brandProfile', 'influencerProfile']);

        return view('admin.users.edit', [
            'editedUser' => $user,
        ]);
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
            'name' => ['required', 'string', 'max:255'],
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

        $user->name = $validated['name'];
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
}
