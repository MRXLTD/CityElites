<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Identity\About;
use App\Domain\Identity\MemberCard;
use App\Domain\Identity\PublicProfile;
use App\Domain\Social\FollowerSync;
use App\Domain\Team\Acting;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\BrandLocation;
use App\Models\BrandNiche;
use App\Models\BrandProfile;
use App\Models\CancelledCard;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Services\ImageCropService;
use App\Support\AppVersion;
use App\Support\PublicCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    /** Past collaborations or open invitations on one page (user decision: pages once there are more than nine). */
    public const PER_PAGE = 9;

    /** Collaborators at a time. */
    public const PEOPLE = 12;

    /**
     * Public profile
     *
     * A creator or brand by username, or by public code (a scanned member
     * card holds `/MXXXX`): identity, socials, standing (score, badge,
     * completed, reply time) and their invitations or past work. Public
     * (user decision 2026-12-18): guests see it too, signed in or not, unless
     * the member keeps it to members (403 `profile_private`). One that nobody
     * can see now answers 403 `profile_unavailable`, without a reason.
     * `items` come in pages of nine; `page` picks one, `pages` says how many.
     */
    public function show(Request $request, string $username): JsonResponse
    {
        $asked = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000'], /** Which list the page is of: `items`, or a brand's `past`. */ 'list' => ['nullable', 'in:items,past']]);
        $page = (int) ($asked['page'] ?? 1);
        $wants = (string) ($asked['list'] ?? 'items');
        [$user, $viewer] = $this->visible($request, $username);

        $about = About::of($user);
        if ($user->account_type === 'influencer') {
            $p = $user->influencerProfile()->with(['socials', 'locations.location', 'niches.contentNiche'])->firstOrFail();
            $work = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Completed->value)->visits()
                ->whereHas('brand.user', fn ($u) => PublicProfile::scope($u, $viewer))
                ->with('offer', 'brand')->latest('completed_at')->latest('id')->paginate(self::PER_PAGE, page: $page);

            return response()->json([
                'type' => 'influencer',
                'username' => (string) $user->username,
                'code' => (string) $user->code,
                'name' => (string) ($p->known_as ?: $user->name),
                /** Their own name, for a creator known by another one (user decision 2026-12-26); null when it is the same. */
                'real_name' => $this->realName($p->known_as, $user->name),
                'image_url' => $p->profileImageUrl(),
                /** The same picture as large as we have it, for the top of the profile. */
                'photo_url' => ($large = ImageCropService::largest($p->profile_image)) ? asset($large) : null,
                /** Up to five, the main one first. */
                'photos' => self::photos($p),
                /** One line under the name. */
                'intro' => $about->intro === null ? null : (string) $about->intro,
                /** The About tab; null when there is nothing in it. */
                'about' => About::shown($user, $about),
                /** The profile opens on About; else, with nothing they wrote themselves, on their collaborations. */
                'about_first' => About::isWritten($about),
                'place' => $p->locations->map(fn ($l) => (string) $l->location?->name)->filter()->implode(' · ') ?: null,
                'niches' => $p->niches->map(fn ($n) => (string) $n->contentNiche?->label())->filter()->values()->all(),
                /** `followers` null: a brand's account, which is only a link. */
                'socials' => self::socials($p),
                /** Followers on all their platforms together, as in the Club and the Desk. */
                'audience' => $p->audience(),
                'locations' => null,
                'open_invitations' => null,
                'standing' => Reputation::forMembers(Reputation::forCreator($p)),
                /**
                 * Their own profile only: the way to the next status, for a bar without numbers (`share` 0 to 100; null for City Elite and everybody else).
                 *
                 * @var array{from: string, to: string, share: int}|null
                 */
                'next_status' => $viewer?->id === $user->id ? Reputation::next($p) : null,
                'rating' => null,
                'reply_time' => (string) $p->averageReplyTimeLabel(),
                /** Average reply time in minutes (null: nothing to measure yet); the app words it. */
                'reply_minutes' => ($m = $p->averageReplyMinutes()) === null ? null : (int) round($m),
                /** For a brand: this creator is on its list (null for everybody else). */
                'saved' => $viewer?->account_type === 'brand' && $viewer->brandProfile
                    ? DB::table('saved_creators')->where('brand_profile_id', $viewer->brandProfile->id)->where('influencer_profile_id', $p->id)->exists()
                    : null,
                'pages' => (int) $work->lastPage(),
                'items' => $work->getCollection()->map(fn (Collaboration $c) => [
                    'id' => (int) $c->offer_id,
                    'code' => (string) $c->offer->code,
                    'title' => (string) $c->offer->displayName(),
                    'subtitle' => (string) $c->brand->business_name,
                    'cover_url' => $c->offer->featureImageUrl(),
                    'date' => (string) $c->completed_at?->toIso8601String(),
                    'any_time' => false,
                    /**
                     * The collaboration itself, for its own page (GET /past/{code}).
                     *
                     * @var string|null
                     */
                    'collaboration' => (string) $c->code,
                ])->values()->all(),
                'past' => null,
                'collaborators' => $this->collaborators($p, $viewer, 1),
                'is_me' => $viewer?->id === $user->id,
                'can_invite' => $viewer?->account_type === 'brand',
            ]);
        }

        $p = $user->brandProfile()->with('locations')->firstOrFail();
        $open = Offer::query()->openToCreators()->where('brand_profile_id', $p->id);
        // What has yet to open to the viewer isn't there for them; the brand itself sees everything.
        if ($viewer?->id !== $user->id) {
            $open = EarlyAccess::scope($open, $viewer?->influencerProfile ? Reputation::forCreator($viewer->influencerProfile)['status'] : 'member');
        }
        $offers = (clone $open)->with(['niches.contentNiche', 'bookingSlots' => fn ($q) => $q->where('is_blackout', false)->where('starts_at', '>', now())->orderBy('starts_at')])->latest('id')->paginate(self::PER_PAGE, page: $wants === 'items' ? $page : 1);
        $niches = $p->niches()->with('contentNiche')->orderBy('id')->get()->map(fn (BrandNiche $n) => (string) $n->contentNiche?->label())->filter()->values()->all();
        $topics = (clone $open)->with('niches.contentNiche')->latest('id')->limit(50)->get();
        $cities = $p->locations->map(fn ($l) => (string) $l->city)->filter()->unique()->values()->all();
        $socials = self::socials($p);
        $counted = collect($socials)->whereNotNull('followers');
        $past = $this->past($p, $viewer, $wants === 'past' ? $page : 1);

        return response()->json([
            'type' => 'brand',
            'username' => (string) $user->username,
            'code' => (string) $user->code,
            'name' => (string) $p->business_name,
            'real_name' => null,
            'image_url' => $p->profileImageUrl(),
            'photo_url' => ($large = ImageCropService::largest($p->profile_image)) ? asset($large) : null,
            'photos' => self::photos($p),
            'intro' => $about->intro === null ? null : (string) $about->intro,
            'about' => About::shown($user, $about),
            'about_first' => About::isWritten($about),
            'place' => $cities ? implode(' · ', $cities) : (($first = $p->locations->first())?->remote ? $first->label() : $first?->formatted_address),
            /** What the brand is about; until it says so, what its open invitations are about. */
            'niches' => $niches ?: $topics->flatMap(fn (Offer $o) => $o->niches->map(fn ($n) => (string) $n->contentNiche?->label()))->filter()->unique()->values()->all(),
            'socials' => $socials,
            /** Followers on all its platforms together (null: none counted yet, or it has no accounts). */
            'audience' => $counted->isEmpty() ? null : (int) $counted->sum('followers'),
            'locations' => [
                'count' => (int) $p->locations->count(),
                'cities' => $cities,
                /** Each of them, by street and city, with the whole address. */
                'places' => $p->locations->sortBy('id')->map(fn (BrandLocation $l) => ['label' => $l->label(), 'address' => (string) $l->formatted_address, 'lat' => (float) $l->latitude, 'lng' => (float) $l->longitude, /** Only where they differ from the brand's own, which stand in About: "Mon to Fri 10:00 – 18:00", a line for each. */ 'hours' => array_map(fn (array $h) => $h['days'].' '.$h['time'], About::hours($l->hours ?? []))])->values()->all(),
            ],
            'open_invitations' => (int) $open->count(),
            'standing' => Reputation::brandForMembers($p),
            'next_status' => null,
            /** What creators gave, on average, from three ratings on ("4.9/5"); before that `label` is null: the brand is new. */
            'rating' => Reputation::brandRating($p),
            'reply_time' => (string) $p->averageReplyTimeLabel(),
            'reply_minutes' => ($m = $p->averageReplyMinutes()) === null ? null : (int) round($m),
            /** For a creator: this brand is on their list (null for everybody else, and for iPhone builds that cannot save one). */
            'saved' => $viewer?->account_type === 'influencer' && $viewer->influencerProfile && ! AppVersion::isBefore($request, AppVersion::SAVES_BRANDS)
                ? DB::table('saved_brands')->where('influencer_profile_id', $viewer->influencerProfile->id)->where('brand_profile_id', $p->id)->exists()
                : null,
            'pages' => (int) $offers->lastPage(),
            'items' => $offers->getCollection()->map(fn (Offer $o) => [
                'id' => (int) $o->id,
                'code' => (string) $o->code,
                'title' => (string) $o->displayName(),
                'subtitle' => (string) $p->business_name,
                'cover_url' => $o->featureImageUrl(),
                /** The next date ahead, never one that has passed. */
                'date' => (string) $o->bookingSlots->first()?->starts_at->toIso8601String(),
                'any_time' => (bool) $o->bookingSlots->first()?->any_time,
                /** @var string|null */
                'collaboration' => null,
            ])->values()->all(),
            /** A brand's past collaborations, the last ones first; more of them with `list=past` (null on a creator's profile: `items` are theirs). */
            'past' => ['pages' => (int) $past->lastPage(), 'items' => $past->getCollection()->map(fn (Collaboration $c) => [
                'id' => (int) $c->offer_id,
                'code' => (string) $c->offer->code,
                'title' => (string) $c->offer->displayName(),
                'subtitle' => (string) ($c->influencer->known_as ?: $c->influencer->user?->name),
                'cover_url' => $c->offer->featureImageUrl(),
                'date' => (string) $c->completed_at?->toIso8601String(),
                'any_time' => false,
                /** @var string|null */
                'collaboration' => (string) $c->code,
            ])->values()->all()],
            /** Whom they have worked with, the last ones first (user decisions 2026-12-26): creators on a brand's profile, brands on a creator's. */
            'collaborators' => $this->collaborators($p, $viewer, 1),
            'is_me' => $viewer?->id === $user->id,
            'can_invite' => false,
        ]);
    }

    /**
     * Whom a member has worked with
     *
     * More of a profile's `collaborators`, twelve at a time, the last ones first.
     */
    public function more(Request $request, string $username): JsonResponse
    {
        $page = (int) $request->validate(['page' => ['required', 'integer', 'min:1', 'max:1000']])['page'];
        [$user, $viewer] = $this->visible($request, $username);
        $profile = $user->account_type === 'brand' ? $user->brandProfile()->firstOrFail() : $user->influencerProfile()->firstOrFail();

        return response()->json(['collaborators' => $this->collaborators($profile, $viewer, $page)]);
    }

    /**
     * Whose profile it is, and who looks at it.
     *
     * @return array{0: User, 1: User|null}
     */
    private function visible(Request $request, string $username): array
    {
        $user = User::query()
            ->when(PublicCode::isCode($username), fn ($q) => $q->where('code', $username), fn ($q) => $q->where('username', strtolower($username)))
            ->whereIn('account_type', ['influencer', 'brand'])->first();
        if ($user === null) {
            CancelledCard::wasAt($username) ? PublicProfile::unavailable() : abort(404);
        }
        // Guests too: the viewer may be nobody (cookie session or bearer token otherwise).
        $viewer = Acting::viewer($request);
        // Nobody sees a brand or a creator before we approved them, nor whom they blocked or who blocked them.
        if ($user->suspended_at !== null || $user->paused_at !== null || ($viewer?->id !== $user->id && (
            ! $user->isApproved() || ! ($user->brandProfile?->isApproved() ?? true) || Blocks::between($viewer?->id, $user->id)
        ))) {
            PublicProfile::unavailable();
        }
        if (PublicProfile::hidesFrom($user, $viewer)) {
            PublicProfile::refuse();
        }

        return [$user, $viewer];
    }

    /**
     * What a brand has done with creators, where those are still to be seen.
     *
     * @return LengthAwarePaginator<int, Collaboration>
     */
    private function past(BrandProfile $brand, ?User $viewer, int $page): LengthAwarePaginator
    {
        return Collaboration::query()->where('brand_profile_id', $brand->id)->where('status', Status::Completed->value)->visits()
            ->whereHas('influencer.user', fn ($u) => PublicProfile::scope($u->whereNull('suspended_at')->whereNull('paused_at')->where('account_status', '>=', 2)->whereNotIn('id', Blocks::around($viewer?->id)), $viewer))
            ->with('offer', 'influencer.user')->latest('completed_at')->latest('id')->paginate(self::PER_PAGE, page: $page);
    }

    /** @return array{total: int, page: int, pages: int, people: list<array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, rating: float|null, elite: bool}>} */
    private function collaborators(BrandProfile|InfluencerProfile $whose, ?User $viewer, int $page): array
    {
        [$mine, $theirs, $model] = $whose instanceof BrandProfile
            ? ['brand_profile_id', 'influencer_profile_id', new InfluencerProfile]
            : ['influencer_profile_id', 'brand_profile_id', new BrandProfile];
        $table = $model->getTable();
        $last = Collaboration::query()->where($mine, $whose->id)->where('status', Status::Completed->value)->visits()
            ->groupBy($theirs)->select($theirs, DB::raw('MAX(completed_at) AS last_at'));
        $found = $model->newQuery()->select("{$table}.*")
            ->joinSub($last, 'work', "work.{$theirs}", '=', "{$table}.id")
            ->whereHas('user', fn ($u) => PublicProfile::scope($u->whereNull('suspended_at')->whereNull('paused_at')->when($whose instanceof BrandProfile, fn ($q) => $q->where('account_type', 'influencer')->where('account_status', '>=', 2)), $viewer))
            // Nobody sees a brand before we approved it.
            ->when($whose instanceof InfluencerProfile, fn ($q) => $q->whereNotNull("{$table}.approved_at"))
            ->whereNotIn("{$table}.user_id", Blocks::around($viewer?->id))
            ->with($whose instanceof BrandProfile ? ['user', 'socials', 'locations' => fn ($l) => $l->with('location')->orderBy('sort_order')] : ['user', 'locations'])
            ->orderByDesc('work.last_at')->orderByDesc("{$table}.id")
            ->paginate(self::PEOPLE, ['*'], 'page', $page);

        $people = [];
        foreach ($found->getCollection() as $p) {
            $people[] = $p instanceof BrandProfile ? MemberCard::brand($p) : MemberCard::creator($p);
        }

        return ['total' => (int) $found->total(), 'page' => (int) $found->currentPage(), 'pages' => (int) $found->lastPage(), 'people' => $people];
    }

    /** @return list<array{image_url: string, photo_url: string}> */
    private static function photos(InfluencerProfile|BrandProfile $p): array
    {
        return $p->photos()->map(fn (ProfilePhoto $photo) => ['image_url' => (string) $photo->url(), 'photo_url' => (string) $photo->largeUrl()])->values()->all();
    }

    /** @return list<array{platform: string, username: string, followers: int|null}> */
    private static function socials(InfluencerProfile|BrandProfile $p): array
    {
        if ($p instanceof BrandProfile) {
            // Builds from before read a number there.
            return AppVersion::isBefore(request(), AppVersion::BRANDS_HAVE_SOCIALS) ? []
                : FollowerSync::counts($p->socials ?? []);
        }

        return $p->socials->map(fn ($s) => ['platform' => (string) $s->platform, 'username' => (string) $s->username, 'followers' => (int) $s->following_count])->values()->all();
    }

    private function realName(?string $knownAs, ?string $name): ?string
    {
        $knownAs = trim((string) $knownAs);
        $name = trim((string) $name);

        return $knownAs === '' || $name === '' || mb_strtolower($knownAs) === mb_strtolower($name) ? null : $name;
    }
}
