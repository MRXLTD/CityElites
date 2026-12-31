<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Reputation;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\InfluencerProfile;
use App\Models\User;
use App\Services\ImageCropService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClubController extends Controller
{
    public const PER_PAGE = 24;

    /** City Elites in the row of their own; any more stand first among the others. */
    public const SHELF = 24;

    public const PLATFORMS = ['instagram', 'tiktok', 'youtube', 'x', 'facebook'];

    /**
     * The Club
     *
     * The creators a brand can meet and invite: approved members with a
     * complete profile, never suspended ones. Search by name or handle;
     * filter by niche, home city (name prefix), platform and audience size,
     * and by those the brand has saved. Higher statuses come first; with `shelf`
     * City Elites come apart, in `elites`. Each member carries their
     * standing, audience and city; their profile (`/{username}`) has the
     * Invite button.
     *
     * @response array{data: array<int, array{code: string, username: string, name: string, image_url: string|null, photo_url: string|null, city: string|null, niches: list<string>, platforms: list<string>, audience: int, saved: bool, standing: array{status: string, badge: array{tier: string, label: string}|null, rated: int, completed: int}}>, elites: array<int, array{code: string, username: string, name: string, image_url: string|null, photo_url: string|null, city: string|null, niches: list<string>, platforms: list<string>, audience: int, saved: bool, standing: array{status: string, badge: array{tier: string, label: string}|null, rated: int, completed: int}}>, meta: array{total: int, page: int, last_page: int, saved: int}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        Plans::require($brand, Feature::Club);
        // A query says true and false in words; the rule below knows only 1 and 0.
        foreach (['saved', 'shelf'] as $flag) {
            if (in_array($request->query($flag), ['true', 'false'], true)) {
                $request->merge([$flag => $request->boolean($flag)]);
            }
        }
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'niche' => ['nullable', 'integer'],
            'city' => ['nullable', 'string', 'max:60'],
            'platform' => ['nullable', 'string', Rule::in(self::PLATFORMS)],
            'min_audience' => ['nullable', 'integer', 'min:0'],
            /** Only the creators this brand has saved. */
            'saved' => ['nullable', 'boolean'],
            /** City Elites apart: in `elites` on the first page, and no longer in `data` or its total. */
            'shelf' => ['nullable', 'boolean'],
            /** `status` (default): the higher statuses first, then the larger audience. */
            'sort' => ['nullable', 'string', Rule::in(['status', 'audience', 'newest'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $like = fn (string $s) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);

        // Each creator's audience: every platform added up (InfluencerProfile::audience()).
        $audience = DB::table('influencer_social_accounts')->select('influencer_profile_id', DB::raw('SUM(following_count) as audience'))->groupBy('influencer_profile_id');

        $saved = DB::table('saved_creators')->where('brand_profile_id', $brand->id)->select('influencer_profile_id');

        $everyone = self::members($request->user());

        $query = (clone $everyone)
            ->select('influencer_profiles.*', DB::raw('COALESCE(aud.audience, 0) as audience'))
            ->leftJoinSub($audience, 'aud', 'aud.influencer_profile_id', '=', 'influencer_profiles.id')
            ->when($request->boolean('saved'), fn (Builder $q) => $q->whereIn('influencer_profiles.id', clone $saved))
            ->when($f['q'] ?? null, function (Builder $q, string $term) use ($like) {
                $t = '%'.$like(trim($term)).'%';
                $q->where(fn (Builder $w) => $w->where('influencer_profiles.known_as', 'ilike', $t)
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'ilike', $t)->orWhere('username', 'ilike', $t)));
            })
            ->when($f['niche'] ?? null, fn (Builder $q, int $id) => $q->whereHas('niches', fn (Builder $n) => $n->where('content_niche_id', $id)))
            ->when($f['city'] ?? null, fn (Builder $q, string $city) => $q->whereHas('locations.location', fn (Builder $l) => $l->where('name', 'ilike', $like(trim($city)).'%')))
            ->when($f['platform'] ?? null, fn (Builder $q, string $p) => $q->whereHas('socials', fn (Builder $s) => $s->where('platform', $p)))
            ->when($f['min_audience'] ?? null, fn (Builder $q, int $n) => $q->where(DB::raw('COALESCE(aud.audience, 0)'), '>=', $n))
            ->with(['user', 'socials', 'niches.contentNiche', 'locations' => fn ($l) => $l->with('location')->orderBy('sort_order')]);

        match ($f['sort'] ?? 'status') {
            'newest' => $query,
            'audience' => $query->orderByDesc('audience'),
            default => $query->orderByDesc('influencer_profiles.status_rank')->orderByDesc('audience'),
        };
        $query->orderByDesc('influencer_profiles.id');
        $number = (int) ($f['page'] ?? 1);
        // The same row on every page, so nobody is missed or comes twice.
        $elites = $request->boolean('shelf')
            ? (clone $query)->where('influencer_profiles.status_rank', Reputation::rank('city_elite'))->limit(self::SHELF)->get()
            : (new InfluencerProfile)->newCollection();
        $page = $query->when($elites->isNotEmpty(), fn (Builder $q) => $q->whereNotIn('influencer_profiles.id', $elites->modelKeys()))
            ->paginate(self::PER_PAGE, ['*'], 'page', $number);
        $mine = (clone $saved)->whereIn('influencer_profile_id', [...$page->getCollection()->modelKeys(), ...$elites->modelKeys()])->pluck('influencer_profile_id')->all();
        $row = function (InfluencerProfile $p) use ($mine) {
            $standing = Reputation::forCreator($p);

            return [
                'code' => (string) $p->user->code,
                'username' => (string) $p->user->username,
                'name' => (string) ($p->known_as ?: $p->user->name),
                'image_url' => $p->profileImageUrl(),
                /** The same picture as large as we have it. */
                'photo_url' => ($large = ImageCropService::largest($p->profile_image)) ? asset($large) : null,
                'city' => $p->locations->first()?->location?->name,
                'niches' => $p->niches->map(fn ($n) => (string) $n->contentNiche?->label())->filter()->values()->all(),
                'platforms' => $p->socials->pluck('platform')->map(fn ($s) => (string) $s)->unique()->values()->all(),
                'audience' => (int) $p->getAttribute('audience'),
                'saved' => in_array($p->id, $mine, false),
                'standing' => [
                    'status' => (string) $standing['status'],
                    'badge' => $standing['badge'] ? ['tier' => (string) $standing['badge']['tier'], 'label' => (string) $standing['badge']['label']] : null,
                    'rated' => (int) $standing['rated'],
                    'completed' => (int) $standing['completed'],
                ],
            ];
        };

        return response()->json([
            'data' => $page->getCollection()->map($row)->values()->all(),
            'elites' => $number === 1 ? $elites->map($row)->values()->all() : [],
            'meta' => [
                'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                /** How many there are to choose with `saved`. */
                'saved' => (clone $everyone)->whereIn('influencer_profiles.id', clone $saved)->count(),
            ],
        ]);
    }

    /** Everybody a brand can meet. @return Builder<InfluencerProfile> */
    public static function members(User $brand): Builder
    {
        return InfluencerProfile::query()
            ->whereNotNull('influencer_profiles.profile_completed_at')
            ->whereHas('user', fn (Builder $u) => $u->where('account_type', 'influencer')->where('account_status', '>=', 2)->whereNull('suspended_at')->whereNull('paused_at'))
            ->whereNotIn('influencer_profiles.user_id', Blocks::around($brand->id));
    }
}
