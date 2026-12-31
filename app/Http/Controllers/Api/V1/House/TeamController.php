<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Identity\ConfirmCodes;
use App\Domain\Membership\Setup;
use App\Domain\Membership\SignIns;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamException;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Http\Controllers\Api\V1\SecurityController;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The brand's team (Settings → Manage team, user decision 2026-12-25): invited
 * by email, assigned to locations, as a manager or as staff (user decision
 * 2026-12-30). Their locations decide which visits they hear about. For managers
 * alone (EnsureManager).
 */
class TeamController extends Controller
{
    public function __construct(private readonly Team $team) {}

    /**
     * The team
     *
     * Who works for the brand, whoever opened it first, and who is invited.
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function index(Request $request): array
    {
        $brand = $request->user()->brandProfile;
        $me = Acting::login($request);
        $places = $brand->locations()->get()->keyBy('id');

        return [
            'members' => Team::of($brand)->map(fn (TeamMember $m) => [
                'id' => (int) $m->id,
                'name' => (string) $m->user->name,
                'email' => (string) $m->user->email,
                'access' => $m->access(),
                'main' => $m->main,
                'you' => $m->user->is($me),
                'all_locations' => $m->all_locations,
                'location_ids' => $m->locations->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'places' => self::labels($places, $m->all_locations ? [] : $m->locations->modelKeys()),
                'last_active_at' => collect(SignIns::of($m->user))->max('last_active_at'),
            ])->all(),
            'invites' => TeamInvite::query()->where('brand_profile_id', $brand->id)->orderBy('id')->get()->map(fn (TeamInvite $i) => [
                'id' => (int) $i->id,
                'email' => (string) $i->email,
                'access' => (string) $i->role,
                'all_locations' => $i->all_locations,
                'places' => self::labels($places, $i->all_locations ? [] : (array) $i->location_ids),
                'sent_at' => (string) $i->sent_at->toIso8601String(),
                'expired' => $i->expires_at->isPast(),
            ])->all(),
            'max' => Team::MAX,
        ];
    }

    /**
     * Invite somebody into the team
     *
     * By `email`: they get a link that lets them join within 14 days, with the
     * login they have or a new one. `location_ids` are where they work; leave
     * them out for every location. `access`: `staff` (the usual) or `manager`. Inviting the same address again sends a new
     * link. The answer is the team, and never says whose address it is.
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function invite(Request $request): array
    {
        $brand = $request->user()->brandProfile;
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'access' => ['sometimes', Rule::in(TeamMember::ROLES)],
            'location_ids' => ['sometimes', 'nullable', 'array', 'max:'.BrandProfile::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'distinct', Rule::exists('brand_locations', 'id')->where('brand_profile_id', $brand->id)],
        ]);
        Setup::require($request->user());
        $this->team->invite($brand, Acting::login($request), $data['email'], $data['location_ids'] ?? null ?: null, $data['access'] ?? TeamMember::STAFF);

        return $this->index($request);
    }

    /**
     * Send an invitation again
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function resend(Request $request, TeamInvite $invite): array
    {
        abort_unless($invite->brand_profile_id === $request->user()->brandProfile->id, 404);
        $this->team->resend($invite, Acting::login($request));

        return $this->index($request);
    }

    /**
     * Withdraw an invitation
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function withdraw(Request $request, TeamInvite $invite): array
    {
        abort_unless($invite->brand_profile_id === $request->user()->brandProfile->id, 404);
        $invite->delete();

        return $this->index($request);
    }

    /**
     * Change where somebody works, and what they may do
     *
     * What is left out stays. `location_ids`: the places they hear about; null for
     * every location. `access`: `manager` or `staff`; not the owner's (`main_stays`)
     * and not your own.
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function update(Request $request, TeamMember $seat): array
    {
        $brand = $request->user()->brandProfile;
        abort_unless($seat->brand_profile_id === $brand->id, 404);
        $data = $request->validate([
            'access' => ['sometimes', Rule::in(TeamMember::ROLES)],
            'location_ids' => ['sometimes', 'nullable', 'array', 'max:'.BrandProfile::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'distinct', Rule::exists('brand_locations', 'id')->where('brand_profile_id', $brand->id)],
        ]);
        if (isset($data['access']) && $data['access'] !== $seat->role) {
            abort_if($seat->user->is(Acting::login($request)), 404);
            $this->team->setRole($seat, $data['access']);
        }
        if (array_key_exists('location_ids', $data)) {
            $this->team->assign($seat, $data['location_ids'] ?: null);
        }

        return $this->index($request);
    }

    /**
     * Take somebody out of the team
     *
     * Not whoever opened the brand (`main_stays`), and not yourself: that is
     * POST /me/leave-team.
     *
     * @response array{members: list<array{id: int, name: string, email: string, access: 'owner'|'manager'|'staff', main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, access: 'manager'|'staff', all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function destroy(Request $request, TeamMember $seat): array
    {
        abort_unless($seat->brand_profile_id === $request->user()->brandProfile->id && ! $seat->user->is(Acting::login($request)), 404);
        $this->team->remove($seat);

        return $this->index($request);
    }

    /**
     * Hand the brand on
     *
     * To somebody in the team, who becomes its owner; you go on as a manager. For
     * the owner alone (`only_main`), confirmed with the `password` or a `code` from
     * POST /account/confirm-code (`handover`). `signed_in` is false when you have to
     * log in again, with the same email address and password as before.
     *
     * @response array{handed_over: true, signed_in: bool}
     */
    public function handOver(Request $request, TeamMember $seat, ConfirmCodes $codes): array
    {
        $acting = Acting::for($request->user());
        abort_unless($seat->brand_profile_id === $request->user()->brandProfile->id && ! $seat->main, 404);
        if (! $acting->isMain()) {
            throw TeamException::onlyMain((string) Team::main($seat->brand)?->name);
        }
        $data = $request->validate([
            'password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['required_without:password', 'nullable', 'string', 'size:6'],
        ]);
        SecurityController::confirmIsMember($acting->login, $codes->to('handover'), $data['password'] ?? null, $data['code'] ?? null);

        $stays = $this->team->handOver($seat)->is($acting->login);
        AppNotification::toPerson($seat->user, 'team_owner', w('You own {brand} now', ['brand' => $seat->brand->business_name]), w('{login} has handed the brand on to you.', ['login' => $acting->login->name]), '/house/team', $seat->brand);
        if (! $stays && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ['handed_over' => true, 'signed_in' => $stays];
    }

    /**
     * @param  Collection<int, BrandLocation>  $places
     * @param  list<int>  $ids
     * @return list<string>
     */
    private static function labels(Collection $places, array $ids): array
    {
        return array_values(array_filter(array_map(fn ($id) => $places->get($id)?->label(), $ids)));
    }
}
