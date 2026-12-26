<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Team\Acting;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\User;
use App\Services\ImageCropService;
use App\Support\PublicCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    /** Past collaborations or open invitations on one page (user decision: pages once there are more than nine). */
    public const PER_PAGE = 9;

    /**
     * Public profile
     *
     * A creator or brand by username, or by public code (a scanned member
     * card holds `/MXXXX`): identity, socials, standing (score, badge,
     * completed, reply time) and their invitations or past work. Public
     * (user decision 2026-12-18): guests see it too, signed in or not.
     * `items` come in pages of nine; `page` picks one, `pages` says how many.
     */
    public function show(Request $request, string $username): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000']])['page'] ?? 1);
        $user = User::query()
            ->when(PublicCode::isCode($username), fn ($q) => $q->where('code', $username), fn ($q) => $q->where('username', strtolower($username)))
            ->whereIn('account_type', ['influencer', 'brand'])->whereNull('suspended_at')->whereNull('paused_at')->firstOrFail();
        // Guests too: the viewer may be nobody (cookie session or bearer token otherwise).
        $viewer = Acting::viewer($request);
        // Guests only where the member lets them; nobody sees a brand before we approved it, nor whom they blocked or who blocked them.
        abort_unless($viewer?->id === $user->id || (
            ($viewer !== null || $user->guests_see_profile)
            && ($user->brandProfile?->isApproved() ?? true)
            && ! Blocks::between($viewer?->id, $user->id)
        ), 404);

        if ($user->account_type === 'influencer') {
            $p = $user->influencerProfile()->with(['socials', 'locations.location', 'niches.contentNiche'])->firstOrFail();
            $work = Collaboration::query()->where('influencer_profile_id', $p->id)->where('status', Status::Completed->value)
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
                'place' => $p->locations->map(fn ($l) => (string) $l->location?->name)->filter()->implode(' · ') ?: null,
                'niches' => $p->niches->map(fn ($n) => (string) $n->contentNiche?->name)->filter()->values()->all(),
                'socials' => $p->socials->map(fn ($s) => ['platform' => (string) $s->platform, 'username' => (string) $s->username, 'followers' => (int) $s->following_count, 'proven' => $s->proven_at !== null])->values()->all(),
                /** Followers on all their platforms together, as in the Club and the Desk. */
                'audience' => $p->audience(),
                'locations' => null,
                'open_invitations' => null,
                'standing' => Reputation::forMembers(Reputation::forCreator($p)),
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
                ])->values()->all(),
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
        $offers = (clone $open)->with(['niches.contentNiche', 'bookingSlots' => fn ($q) => $q->where('is_blackout', false)->where('starts_at', '>', now())->orderBy('starts_at')])->latest('id')->paginate(self::PER_PAGE, page: $page);
        $about = (clone $open)->with('niches.contentNiche')->latest('id')->limit(50)->get();
        $cities = $p->locations->map(fn ($l) => (string) $l->city)->filter()->unique()->values()->all();

        return response()->json([
            'type' => 'brand',
            'username' => (string) $user->username,
            'code' => (string) $user->code,
            'name' => (string) $p->business_name,
            'real_name' => null,
            'image_url' => $p->profileImageUrl(),
            'photo_url' => ($large = ImageCropService::largest($p->profile_image)) ? asset($large) : null,
            'place' => $cities ? implode(' · ', $cities) : $p->locations->first()?->formatted_address,
            /** What their open invitations are about. */
            'niches' => $about->flatMap(fn (Offer $o) => $o->niches->map(fn ($n) => (string) $n->contentNiche?->name))->filter()->unique()->values()->all(),
            'socials' => [],
            'audience' => null,
            'locations' => ['count' => (int) $p->locations->count(), 'cities' => $cities],
            'open_invitations' => (int) $open->count(),
            'standing' => Reputation::brandForMembers($p),
            /** What creators gave, on average, from three ratings on ("4.9/5"); before that `label` is null: the brand is new. */
            'rating' => Reputation::brandRating($p),
            'reply_time' => (string) $p->averageReplyTimeLabel(),
            'reply_minutes' => ($m = $p->averageReplyMinutes()) === null ? null : (int) round($m),
            'saved' => null,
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
            ])->values()->all(),
            'is_me' => $viewer?->id === $user->id,
            'can_invite' => false,
        ]);
    }

    private function realName(?string $knownAs, ?string $name): ?string
    {
        $knownAs = trim((string) $knownAs);
        $name = trim((string) $name);

        return $knownAs === '' || $name === '' || mb_strtolower($knownAs) === mb_strtolower($name) ? null : $name;
    }
}
