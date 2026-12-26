<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Membership\Setup;
use App\Domain\Membership\SignIns;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamInvite;
use App\Domain\Team\TeamMember;
use App\Http\Controllers\Controller;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The brand's team (Settings → Manage team, user decision 2026-12-25): invited
 * by email, assigned to locations, everybody with the same access. Their
 * locations decide which visits they hear about.
 */
class TeamController extends Controller
{
    public function __construct(private readonly Team $team) {}

    /**
     * The team
     *
     * Who works for the brand, whoever opened it first, and who is invited.
     *
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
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
     * them out for every location. Inviting the same address again sends a new
     * link. The answer is the team, and never says whose address it is.
     *
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function invite(Request $request): array
    {
        $brand = $request->user()->brandProfile;
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'location_ids' => ['sometimes', 'nullable', 'array', 'max:'.BrandProfile::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'distinct', Rule::exists('brand_locations', 'id')->where('brand_profile_id', $brand->id)],
        ]);
        Setup::require($request->user());
        $this->team->invite($brand, Acting::login($request), $data['email'], $data['location_ids'] ?? null ?: null);

        return $this->index($request);
    }

    /**
     * Send an invitation again
     *
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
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
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function withdraw(Request $request, TeamInvite $invite): array
    {
        abort_unless($invite->brand_profile_id === $request->user()->brandProfile->id, 404);
        $invite->delete();

        return $this->index($request);
    }

    /**
     * Change where somebody works
     *
     * `location_ids`: the places they hear about; null for every location.
     *
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function update(Request $request, TeamMember $seat): array
    {
        $brand = $request->user()->brandProfile;
        abort_unless($seat->brand_profile_id === $brand->id, 404);
        $data = $request->validate([
            'location_ids' => ['present', 'nullable', 'array', 'max:'.BrandProfile::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'distinct', Rule::exists('brand_locations', 'id')->where('brand_profile_id', $brand->id)],
        ]);
        $this->team->assign($seat, $data['location_ids'] ?: null);

        return $this->index($request);
    }

    /**
     * Take somebody out of the team
     *
     * Not whoever opened the brand (`main_stays`), and not yourself: that is
     * POST /me/leave-team.
     *
     * @response array{members: list<array{id: int, name: string, email: string, main: bool, you: bool, all_locations: bool, location_ids: list<int>, places: list<string>, last_active_at: string|null}>, invites: list<array{id: int, email: string, all_locations: bool, places: list<string>, sent_at: string, expired: bool}>, max: int}
     */
    public function destroy(Request $request, TeamMember $seat): array
    {
        abort_unless($seat->brand_profile_id === $request->user()->brandProfile->id && ! $seat->user->is(Acting::login($request)), 404);
        $this->team->remove($seat);

        return $this->index($request);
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
