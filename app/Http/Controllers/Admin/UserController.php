<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Validation\ValidationException;
use App\Domain\Identity\Languages;
use App\Domain\Billing\PlanException;
use App\Domain\Collaboration\CollaborationMachine;
use App\Domain\Collaboration\Places;
use App\Domain\Collaboration\Removal;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\About;
use App\Domain\Identity\ProfilePhotos;
use App\Domain\Membership\Setup;
use App\Domain\Social\FollowerSync;
use App\Domain\Team\Team;
use App\Domain\Team\TeamException;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Domain\Trust\Block;
use App\Domain\Trust\Report;
use App\Domain\Membership\MembershipService;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Controller;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\ContentNiche;
use App\Models\InfluencerLocation;
use App\Models\InfluencerProfile;
use App\Models\InfluencerSocial;
use App\Models\Location;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

use function Illuminate\Support\defer;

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

    public const STATES = [
        'all' => 'Any state',
        'unapproved' => 'Not approved yet',
        'unverified' => 'Email not verified',
        'incomplete' => 'Still setting up',
        'suspended' => 'Suspended',
    ];

    /** users.account_status, in words. */
    public const ACCOUNT_STATUSES = [0 => 'Registered (email not verified)', 1 => 'Email verified', 2 => 'Approved member'];

    public function index(Request $request): View
    {
        $validTypes = ['all', 'brand', 'influencer', 'team', 'admin'];
        $type = $request->query('type', 'all');
        $type = in_array($type, $validTypes, true) ? $type : 'all';

        $search = trim((string) $request->query('q', ''));
        $state = (string) $request->query('state', 'all');
        $state = array_key_exists($state, self::STATES) ? $state : 'all';

        $users = User::query()
            ->with(['brandProfile', 'influencerProfile', 'seats.brand'])
            ->when($state !== 'all', fn ($query) => self::inState($query, $state))
            ->when($type !== 'all', fn ($query) => $query->where('account_type', $type))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('username', 'ilike', $like)
                        ->orWhere('code', strtoupper(trim($like, '%')))
                        ->orWhere('card_number', preg_replace('/\s+/', '', trim($like, '%')))
                        ->orWhereHas('brandProfile', fn ($b) => $b->where('business_name', 'ilike', $like))
                        ->orWhereHas('seats.brand', fn ($b) => $b->where('business_name', 'ilike', $like))
                        ->orWhereHas('influencerProfile', fn ($i) => $i->where('known_as', 'ilike', $like)
                            ->orWhereHas('socials', fn ($s) => $s->where('username', 'ilike', ltrim(trim($like, '%'), '@'))));
                });
            })
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'type' => $type,
            'search' => $search,
            'state' => $state,
            'states' => self::STATES,
        ]);
    }

    /** @param Builder<User> $query */
    private static function inState($query, string $state): void
    {
        match ($state) {
            'suspended' => $query->whereNotNull('suspended_at'),
            'unverified' => $query->where('account_type', '!=', 'admin')->where('account_status', 0),
            'unapproved' => $query->where('account_type', '!=', 'admin')->where('account_status', 1),
            'incomplete' => $query->whereIn('account_type', ['influencer', 'brand'])->whereNull('setup_completed_at'),
            default => null,
        };
    }

    public function edit(User $user): View
    {
        $user->loadMissing([
            'brandProfile.locations',
            'influencerProfile.locations.location',
            'influencerProfile.socials',
            'influencerProfile.niches',
        ]);

        return view('admin.users.edit', [
            'editedUser' => $user,
            'niches' => ContentNiche::orderBy('sort_order')->get(),
            'selectedNicheIds' => ProfilePhotos::profile($user)?->niches->pluck('content_niche_id')->all() ?? [],
            // The member as the app shows them: standing (figures here, words in the app), tier, recent notifications.
            'rating' => $user->brandProfile ? Reputation::brandRating($user->brandProfile) : null,
            'standing' => $user->influencerProfile ? Reputation::forCreator($user->influencerProfile) : ($user->brandProfile ? Reputation::forBrand($user->brandProfile) : null),
            'notifications' => $user->appNotifications()->latest('id')->limit(15)->get(),
            'live' => Removal::liveCount($user),
            'missing' => self::missingFromProfile($user),
            'savedCreators' => $user->brandProfile ? DB::table('saved_creators')->where('brand_profile_id', $user->brandProfile->id)->count() : 0,
            // How many brands a creator saved; how many creators saved this brand.
            'savedBrands' => $user->influencerProfile ? DB::table('saved_brands')->where('influencer_profile_id', $user->influencerProfile->id)->count() : 0,
            'savedBy' => $user->brandProfile ? DB::table('saved_brands')->where('brand_profile_id', $user->brandProfile->id)->count() : 0,
            'lastDay' => DB::table('member_days')->where('user_id', $user->id)->max('day'),
            'reports' => Report::query()->where('reported_user_id', $user->id)->latest('id')->limit(10)->get(),
            'blocks' => Block::query()->where('user_id', $user->id)->with('blocked')->latest('id')->get(),
            // A brand's people, or the brands a person works for.
            'team' => $user->brandProfile ? Team::of($user->brandProfile) : collect(),
            'teamInvites' => $user->brandProfile ? TeamInvite::query()->where('brand_profile_id', $user->brandProfile->id)->orderBy('id')->get() : collect(),
            'worksFor' => $user->seats()->with('brand.user')->orderByDesc('main')->orderBy('id')->get()->reject(fn (TeamMember $s) => $s->brand->user_id === $user->id)->values(),
        ]);
    }

    /** Takes somebody out of a brand's team; whoever opened it stays. */
    public function removeFromTeam(User $user, TeamMember $seat, Team $team): RedirectResponse
    {
        abort_unless($user->brandProfile && $seat->brand_profile_id === $user->brandProfile->id, 404);
        $name = $seat->user->name;
        try {
            $team->remove($seat);
        } catch (TeamException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', "{$name} is no longer in the team.");
    }

    public function changeTeamRole(Request $request, User $user, TeamMember $seat, Team $team): RedirectResponse
    {
        abort_unless($user->brandProfile && $seat->brand_profile_id === $user->brandProfile->id, 404);
        $role = $request->validate(['role' => ['required', Rule::in(TeamMember::ROLES)]])['role'];
        try {
            $team->setRole($seat, $role);
        } catch (TeamException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', "{$seat->user->name} is ".($role === TeamMember::MANAGER ? 'a manager' : 'staff').' now.');
    }

    public function handOverBrand(User $user, TeamMember $seat, Team $team): RedirectResponse
    {
        abort_unless($user->brandProfile && $seat->brand_profile_id === $user->brandProfile->id && ! $seat->main, 404);
        $before = $team->handOver($seat);

        return back()->with('admin_success', "{$seat->user->name} owns the brand now, and {$before->name} is a manager.");
    }

    public function withdrawInvite(User $user, TeamInvite $invite): RedirectResponse
    {
        abort_unless($user->brandProfile && $invite->brand_profile_id === $user->brandProfile->id, 404);
        $invite->delete();

        return back()->with('admin_success', "The invitation for {$invite->email} is withdrawn.");
    }

    /** What still keeps this member out of the Club or from publishing, in words. @return list<string> */
    private static function missingFromProfile(User $user): array
    {
        $missing = [];
        if (in_array($user->account_type, ['admin', 'team'], true)) {
            return $missing;
        }
        if (! $user->isApproved()) {
            $missing[] = ((int) $user->account_status < 1 ? 'Email not verified and not approved' : 'Not approved').': can sign in, but not use the app.';
        }
        $steps = ['password' => 'a password', 'photo' => 'a photo', 'name' => 'their name and city', 'socials' => 'a social media profile', 'birthday' => 'the date of birth', 'phone' => 'a phone number', 'location' => 'a location', 'contact' => 'a contact person'];
        if ($open = Setup::open($user)) {
            $missing[] = 'Still setting up the account, so '.($user->account_type === 'brand' ? 'they cannot publish or invite' : 'they cannot ask for a spot').'. To do: '.implode(', ', array_map(fn (string $s) => $steps[$s], $open)).'.';
        }
        if ($brand = $user->brandProfile) {
            if ($brand->declined_at) {
                $missing[] = 'Declined '.$brand->declined_at->diffForHumans().($brand->decline_reason ? ': '.$brand->decline_reason : '.');
            } elseif (! $brand->isApproved()) {
                $missing[] = 'This brand waits for your approval (Requests).';
            }
        }

        return $missing;
    }

    /** Owners set what other admins may do. At least one owner remains. */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->account_type === 'admin', 404);
        $role = $request->validate(['admin_role' => ['required', Rule::in(array_keys(AdminRoles::LABELS))]])['admin_role'];

        if ($role !== 'owner' && $this->isLastOwner($user)) {
            return back()->with('admin_error', 'At least one owner must remain.');
        }
        $user->forceFill(['admin_role' => $role])->save();

        return back()->with('admin_success', 'Role: '.AdminRoles::LABELS[$role].'.');
    }

    private static function freeUsername(?User $user = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($user) {
            if (strtolower((string) $value) !== $user?->username && ! User::usernameIsFree(strtolower((string) $value), $user?->id)) {
                $fail('This username is taken, or somebody whose card was cancelled had it.');
            }
        };
    }

    /** A suspended owner cannot sign in, so they do not count. */
    private function isLastOwner(User $user): bool
    {
        return $user->account_type === 'admin' && $user->adminRole() === 'owner'
            && User::query()->where('account_type', 'admin')->whereKeyNot($user->id)->whereNull('suspended_at')
                ->where(fn ($q) => $q->whereNull('admin_role')->orWhere('admin_role', 'owner'))->doesntExist();
    }

    /** Approve a member, or step their account back. Admin accounts have no status. */
    public function updateStatus(Request $request, User $user, MembershipService $membership): RedirectResponse
    {
        $admin = $request->user();
        abort_if($user->account_type === 'admin', 404);
        $status = (int) $request->validate(['account_status' => ['required', 'integer', Rule::in(array_keys(self::ACCOUNT_STATUSES))]])['account_status'];

        // Whoever waits under review is approved by their request, with the welcome that belongs to it.
        $asked = $status >= 2 && ! $user->isApproved() ? $user->membershipRequest() : null;
        if ($asked && in_array($asked->status, ['pending', 'waitlisted'], true)) {
            $membership->approve($asked, $admin);

            return back()->with('admin_success', 'Approved. The welcome'.($asked->isCreator() ? ' with the card number' : '').' was emailed.');
        }

        // Not fillable on purpose (see User); this is the one admin action that sets it.
        $user->forceFill([
            'account_status' => $status,
            'email_verified_at' => $status >= 1 ? ($user->email_verified_at ?? now()) : null,
            // Whoever waited for this is welcomed; stepping back takes the welcome along.
            'greet_at' => $status >= 2 ? ($user->isApproved() ? $user->greet_at : now()) : null,
        ])->save();

        return back()->with('admin_success', 'Account status: '.self::ACCOUNT_STATUSES[$status].'.');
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
     * Another card number (user decision 2026-12-30): the one typed, or the next
     * free one. The old number opens nothing any more; the QR stays as it is.
     */
    public function updateCardNumber(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->account_type === 'influencer', 404);
        $typed = preg_replace('/\D/', '', (string) $request->input('card_number'));
        if ($request->boolean('next')) {
            $user->forceFill(['card_number' => null])->save();
            $number = $user->cardNumber();
        } else {
            $problem = match (true) {
                User::isCardNumber($typed) => $typed !== $user->card_number && ! User::cardNumberIsFree($typed) ? 'This number is taken, or a cancelled card had it.' : null,
                strlen($typed) === 8 && User::isCardNumber(substr($typed, 0, 7).User::luhnDigit(substr($typed, 0, 7))) => 'The last digit is a check digit: here it has to be '.User::luhnDigit(substr($typed, 0, 7)).'.',
                in_array($typed[0] ?? '', ['0', '2'], true) => 'A card number never begins with 0 or 2.',
                default => 'Eight digits; the first four repeat two of them (7272, 7777 or 7722).',
            };
            if ($problem !== null) {
                throw ValidationException::withMessages(['card_number' => $problem]);
            }
            $user->forceFill(['card_number' => $typed])->save();
            $number = $typed;
        }

        return back()->with('admin_success', 'The card number is now '.trim(chunk_split($number, 4, ' ')).'.');
    }

    /**
     * Fixes a creator's status, or hands it back to the rules ('auto'). Applies
     * everywhere the status is read (card, finishes, profile, Instant Book)
     * until set back.
     */
    public function updateCreatorStatus(Request $request, User $user): RedirectResponse
    {
        $profile = $user->influencerProfile;
        abort_unless($profile !== null, 404);
        $labels = Reputation::LABELS;
        $data = $request->validate(['status' => ['required', Rule::in(['auto', ...array_keys($labels)])]]);
        $fixed = $data['status'] === 'auto' ? null : $data['status'];

        $profile->forceFill([
            'status_override' => $fixed,
            'status_override_at' => $fixed ? now() : null,
            'status_override_by' => $fixed ? $request->user()->id : null,
        ])->save();
        $profile->refresh();
        // The lists sorted by status follow at once.
        $words = Reputation::words(Reputation::forCreator($profile));

        return back()->with('admin_success', $fixed
            ? 'Status set to '.$labels[$fixed].'. It stays until you set it back to automatic.'
            : 'Status is automatic again: '.$words.'.');
    }

    /** The app's phone format (starts with +) and nobody else's, except for an older value left as it was. */
    private function phoneUnlessUnchanged(User $user, ?string $current): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($user, $current) {
            if ($value === preg_replace('/\s+/', '', (string) $current)) {
                return;
            }
            if (! preg_match('/^\+[1-9][0-9().-]{6,28}$/', (string) $value)) {
                $fail('A phone number starts with + and the country code.');
            } elseif ($other = \App\Domain\Identity\TakenContacts::byPhone((string) $value, $user)) {
                $fail($other->displayName().' has this phone number already.');
            }
        };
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
        $request->merge(array_filter([
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
            'username' => $request->filled('username') ? strtolower(ltrim(trim((string) $request->input('username')), '@')) : null,
            'contact_phone' => $request->filled('contact_phone') ? preg_replace('/\s+/', '', (string) $request->input('contact_phone')) : null,
            'phone' => $request->filled('phone') ? preg_replace('/\s+/', '', (string) $request->input('phone')) : null,
        ], fn ($v) => $v !== null));

        // A brand somebody opened beside their first one has no login of its own; a team member has no page, so no username.
        $noLogin = $user->account_type === 'brand' && blank($user->email);
        $noPage = $user->account_type === 'team';
        $rules = [
            'email' => [Rule::excludeIf($noLogin), 'required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                if (($other = User::findByEmail((string) $value)) && ! $other->is($user)) {
                    $fail($other->displayName().' has this email address already.');
                }
            }],
            'username' => [
                Rule::excludeIf($noPage), 'required', 'string', 'max:255',
                'regex:/^[a-z0-9-]+$/',
                self::freeUsername($user),
                Rule::notIn(User::reservedUsernames()),
            ],
            // Optional for every account type, not just admin rows — a
            // real, useful admin capability (e.g. a locked-out user), not
            // scoped down to just admin-managing-admin.
            'password' => [Rule::excludeIf($noLogin), 'nullable', 'string', 'min:8'],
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
            $rules['contact_phone'] = ['nullable', 'string', 'max:30', $this->phoneUnlessUnchanged($user, $user->brandProfile?->contact_phone)];
        }

        if ($user->account_type === 'influencer') {
            $rules['known_as'] = ['nullable', 'string', 'max:255'];
            $rules['born_on'] = ['nullable', ...AccountController::birthday()];
            $rules['phone'] = ['nullable', 'string', 'max:30', $this->phoneUnlessUnchanged($user, $user->influencerProfile?->phone)];
        }

        $validated = $request->validate($rules);

        // users.name still exists as a NOT NULL DB column for a brand,
        // but it's an internal placeholder only — kept in sync with
        // contact_name (falling back to business_name while no contact
        // name has been entered) rather than taken from a submitted
        // 'name' field, same convention as
        // AccountSettingsController::updateProfile().
        $user->name = $user->account_type === 'brand'
            ? (($validated['contact_name'] ?? null) ?: $validated['business_name'])
            : $validated['name'];
        if (! $noLogin) {
            $user->email = $validated['email'];
        }
        if (! $noPage) {
            $user->username = strtolower($validated['username']);
        }
        if (in_array($user->account_type, ['brand', 'influencer'], true) && $request->has('guests_see_profile')) {
            $user->guests_see_profile = $request->boolean('guests_see_profile');
        }

        if (! empty($validated['password'])) {
            // password casts as 'hashed' on User — plain assignment
            // hashes it automatically on save(), no Hash::make() needed.
            $user->password = $validated['password'];
            $user->password_set_at = now();
        }

        $user->save();

        if (! empty($validated['password'])) {
            // A new password ends the old sign-ins (except the admin's own, when changing their own).
            $user->signOutEverywhere($user->is($request->user()) ? $request->session()->getId() : null);
        }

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
                'phone' => $validated['phone'] ?? null,
            ]);
            $user->influencerProfile->forceFill(['born_on' => $validated['born_on'] ?? null])->save();
        }

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Account updated.');
    }

    public function suspend(Request $request, User $user, CollaborationMachine $machine): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, "You can't suspend your own account.");

        if (! $user->isSuspended() && $this->isLastOwner($user)) {
            return back()->with('admin_error', 'At least one owner must remain.');
        }

        $user->suspended_at = $user->isSuspended() ? null : now();
        $user->save();

        // Takes effect now, not at the next login: a member's app shows only that they are
        // suspended (EnsureNotSuspended), an admin is out.
        if ($user->account_type === 'admin' && $user->isSuspended()) {
            $user->signOutEverywhere();
        }

        $cancelled = 0;
        if ($user->isSuspended() && $request->boolean('cancel_bookings')) {
            foreach (Removal::live($user) as $booking) {
                $machine->adminCancel($booking, $request->user(), 'The account was suspended');
                $cancelled++;
            }
        }

        return redirect()->route('admin.users.edit', $user)->with(
            'admin_success',
            $user->isSuspended() ? 'Account suspended.'.($cancelled ? " {$cancelled} open booking(s) cancelled, both sides told." : ' Open bookings were left as they are.') : 'Account unsuspended.'
        );
    }

    public function destroy(Request $request, User $user, Removal $removal): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, "You can't delete your own account.");

        if ($this->isLastOwner($user)) {
            return back()->with('admin_error', 'At least one owner must remain.');
        }

        // The holder is kept (Admin → Cancelled cards); the number is never reused.
        try {
            $removal->user($user, 'The account was closed', 'admin');
        } catch (TeamException) {
            return back()->with('admin_error', 'They opened '.$user->seats()->where('main', true)->with('brand')->get()->map(fn (TeamMember $s) => $s->brand->business_name)->implode(', ').'. Delete that brand first.');
        } catch (PlanException $e) {
            return back()->with('admin_error', 'Nothing was deleted: their subscription at Stripe could not be ended. '.$e->getMessage());
        }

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
                self::freeUsername(),
                Rule::notIn(User::reservedUsernames()),
            ],
            'password' => ['required', 'string', 'min:8'],
            'admin_role' => ['required', Rule::in(array_keys(AdminRoles::LABELS))],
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
        $admin->admin_role = $validated['admin_role'];
        $admin->save();

        return redirect()->route('admin.users.edit', $admin)->with('admin_success', 'Admin account created.');
    }

    /** Framed in the browser; it takes the place of the main photo, or is added to the others. */
    public function uploadAvatar(Request $request, User $user, ProfilePhotos $photos): RedirectResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360']]);
        abort_unless(ProfilePhotos::profile($user) !== null, 422);
        $request->boolean('add') ? $photos->add($user, $request->file('avatar'), null, null) : $photos->setMain($user, $request->file('avatar'));

        return back()->with('admin_success', $request->boolean('add') ? 'Photo added.' : 'Profile image updated successfully.');
    }

    /** One of their photos. The next one becomes the main photo; without any they add one before anything else. */
    public function destroyPhoto(User $user, ProfilePhoto $photo, ProfilePhotos $photos): RedirectResponse
    {
        abort_unless($photo->user_id === $user->id, 404);
        $photos->remove($user, $photo, last: true);
        if (! ProfilePhotos::profile($user)?->fresh()?->profile_image) {
            Setup::reopen($user, 'photo');
        }

        return back()->with('admin_success', 'Photo removed.');
    }

    public function mainPhoto(User $user, ProfilePhoto $photo, ProfilePhotos $photos): RedirectResponse
    {
        abort_unless($photo->user_id === $user->id, 404);
        $photos->makeMain($user, $photo);

        return back()->with('admin_success', 'That is the main photo now.');
    }

    /** One part of what they wrote about themselves, or all of it. */
    public function clearAbout(Request $request, User $user): RedirectResponse
    {
        $part = $request->validate(['part' => ['required', Rule::in(['all', 'intro', 'answers', 'details', 'hours', 'links', 'more'])]])['part'];
        $part === 'all' ? About::clear($user) : About::save($user, [$part => null]);

        return back()->with('admin_success', 'Text removed from the profile.');
    }

    /**
     * Manual coordinate entry rather than a live LocationIQ search — kept
     * out of scope for this admin tool (see the accompanying plan's own
     * note on this tradeoff); an admin editing a brand's locations is
     * expected to already have or look up the coordinates.
     */
    public function storeBrandLocation(Request $request, User $user, Places $places): RedirectResponse
    {
        $profile = $user->brandProfile;
        abort_unless($profile, 404);
        // In place of one it has: creators booked there are asked about the new address.
        if ($old = $profile->locations()->find((int) $request->input('replaces'))) {
            $places->change($old, $this->brandPlace($request, $old->remote), $user);

            return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location changed. Creators booked there are asked.');
        }
        $places->add($profile, $this->brandPlace($request));

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location added.');
    }

    public function destroyBrandLocation(Request $request, User $user, BrandLocation $brandLocation, Places $places): RedirectResponse
    {
        abort_unless($brandLocation->brand_profile_id === $user->brandProfile?->id, 403);
        $others = $user->brandProfile->locations()->whereKeyNot($brandLocation->id)->get();
        if ($others->isEmpty()) {
            return redirect()->route('admin.users.edit', $user)->withErrors('A brand needs at least one location.');
        }
        $instead = $others->firstWhere('id', (int) $request->input('instead')) ?? ($brandLocation->remote ? $others->first() : null);
        if ($instead === null && $brandLocation->isInUse()) {
            return redirect()->route('admin.users.edit', $user)->withErrors('An invitation or an open booking uses this location. Choose another one for them.');
        }
        $places->remove($brandLocation, $instead, $user);

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Location removed.');
    }

    /** @return array<string, mixed> */
    private function brandPlace(Request $request, ?bool $remote = null): array
    {
        if ($remote ?? $request->boolean('remote')) {
            $data = $request->validate(['location_id' => ['required', 'integer', Rule::exists('locations', 'id')->whereNotNull('latitude')], 'radius_km' => ['required', Rule::in(Places::RADIUS)]], ['location_id.required' => 'Pick the city from the list.']);

            return Places::area((int) $data['location_id'], (int) $data['radius_km']);
        }

        return $request->validate([
            'formatted_address' => ['required', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]) + ['provider' => 'admin', 'address_line1' => null];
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

        $locations = Location::where('name', 'ilike', addcslashes($query, '%_\\').'%')
            ->orderByDesc('population')
            ->limit(10)
            ->get(['id', 'name', 'country']);

        return response()->json($locations);
    }

    public function storeInfluencerLocation(Request $request, User $user): RedirectResponse
    {
        $profile = $user->influencerProfile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:locations,id'],
        ]);
        // One city, their home: another one takes its place.
        DB::transaction(function () use ($profile, $validated) {
            $profile->locations()->delete();
            $profile->locations()->create(['location_id' => $validated['location_id'], 'sort_order' => 1]);
        });

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'City changed.');
    }

    public function destroyInfluencerLocation(User $user, InfluencerLocation $influencerLocation): RedirectResponse
    {
        abort_unless($influencerLocation->influencer_profile_id === $user->influencerProfile?->id, 403);

        $influencerLocation->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'City removed.');
    }

    public function updateSocials(Request $request, User $user): RedirectResponse
    {
        $profile = ProfilePhotos::profile($user);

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
            // No rows posts nothing at all: that clears them.
            'socials' => ['nullable', 'array', 'max:'.count(AccountController::PLATFORMS)],
            'socials.*.platform' => ['required', 'string', 'distinct', Rule::in(AccountController::PLATFORMS)],
            'socials.*.username' => ['required', 'string', 'max:255'],
        ]);

        \App\Domain\Social\TakenHandles::refuse($user, $validated['socials'] ?? []);
        // Handles only, admins included: a creator's follower count is crawled.
        $profile->syncSocials($validated['socials'] ?? []);

        FollowerSync::afterResponse($user->influencerProfile?->id);
        FollowerSync::afterBrandResponse($user->brandProfile?->id);

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Social media profiles updated.');
    }

    /** Count every handle of this member now. */
    public function crawl(User $user): RedirectResponse
    {
        abort_unless($user->influencerProfile || $user->brandProfile, 404);
        self::countLater('user:'.$user->id, $user->brandProfile?->socials ?? $user->influencerProfile?->socials->map(fn ($s) => ['platform' => $s->platform, 'username' => $s->username])->all() ?? []);

        return back()->with('admin_success', self::COUNTING);
    }

    public const string COUNTING = 'Counting now. It takes up to two minutes; what came of it stands beside the button.';

    /** After the answer: a paid lookup may take longer than a page may. @param array<int, array{platform: string, username: string}> $handles */
    public static function countLater(string $who, array $handles): void
    {
        Cache::put('counted:'.$who, 'Counting…', now()->addMinutes(5));
        defer(function () use ($who, $handles) {
            set_time_limit(300);
            Cache::put('counted:'.$who, self::crawlSummary(app(FollowerSync::class)->lookupHandles($handles)), now()->addHour());
        });
    }

    /** What the last count of this hour brought, in words. */
    public static function counted(string $who): ?string
    {
        return Cache::get('counted:'.$who);
    }

    /** @param array<string, string> $result */
    public static function crawlSummary(array $result): string
    {
        return $result === [] ? 'There are no handles to count.' : collect($result)->map(fn ($what, $platform) => (InfluencerSocial::PLATFORM_LABELS[$platform] ?? $platform).': '.$what)->implode('. ').'.';
    }

    public function updateContent(Request $request, User $user): RedirectResponse
    {
        $profile = ProfilePhotos::profile($user);

        abort_unless($profile, 404);

        $validated = $request->validate([
            'niches' => ['nullable', 'array', 'max:'.InfluencerProfile::MAX_NICHES],
            'niches.*' => ['integer', 'exists:content_niches,id'],
            'languages' => ['nullable', 'array', 'max:'.Languages::MAX],
            'languages.*' => ['string', Rule::in(array_keys(Languages::NAMES))],
        ]);
        if ($profile instanceof InfluencerProfile) {
            // The order they chose stays; new ones come after.
            $chosen = $validated['languages'] ?? [];
            $kept = array_values(array_intersect(Languages::of($profile), $chosen));
            $profile->forceFill(['languages' => [...$kept, ...array_values(array_diff($chosen, $kept))] ?: null])->save();
        }

        DB::transaction(function () use ($profile, $validated) {
            $profile->niches()->delete();

            foreach ($validated['niches'] ?? [] as $nicheId) {
                $profile->niches()->create(['content_niche_id' => $nicheId]);
            }
        });

        return redirect()->route('admin.users.edit', $user)->with('admin_success', $profile instanceof InfluencerProfile ? 'Niches and languages updated.' : 'Niches updated.');
    }
}
