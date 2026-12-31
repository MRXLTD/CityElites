<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationEvent;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Notices\Waiting;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\InfluencerSocial;
use App\Models\Offer;
use App\Services\ImageCropService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeskController extends Controller
{
    /** Next arrivals to swipe through, and faces on the Club's card. */
    private const COMING = 8;

    private const FACES = 6;

    /** Faces on the card of what is open. */
    private const OPEN = 4;

    /**
     * A brand's Home
     *
     * What needs the brand's attention now: `open`, the first of whatever waits for
     * its answer (`counts.waiting`) and then of the invitations it sent that wait for
     * the creator's (`counts.sent`), `word` saying what each is about; the next
     * arrivals (`coming`, the soonest first), deliveries to approve; how the
     * brand is doing, and a few faces from the Club (`club_faces`).
     *
     * @response array{business_name: string, counts: array{requests: int, waiting: int, sent: int, today: int, upcoming: int, to_approve: int, live_invitations: int}, insights: array{total_reach: int, approval_rate: int|null, response_minutes: int|null, requests_this_week: int, completed: int, top_invitations: list<array{code: string, title: string, cover_url: string|null, images: list<string>, requests: int}>}, numbers: bool, rating: string|null, next: CollaborationResource|null, next_photo_url: string|null, coming: list<array{booking: CollaborationResource, photo_url: string|null}>, club_faces: list<string>, open: list<array{booking: CollaborationResource, kind: string, word: string}>, requests: CollaborationResource[], arrivals: CollaborationResource[]}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);

        $mine = fn () => Collaboration::query()->where('brand_profile_id', $brand->id);
        $with = ['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location'];

        $home = Waiting::onHome($request->user(), self::OPEN);
        // For iPhone builds before 0.24.0, which show requests alone: not the invitations it sent itself (user decision 2026-12-25).
        $toAnswer = fn () => $mine()->where('status', Status::Requested->value)->where('initiated_by', 'influencer');
        $requests = $toAnswer()->with($with)->highestStatusFirst()->latest('id')->limit(5)->get();
        $arrivals = $mine()->where('status', Status::Confirmed->value)
            ->visitOn()
            ->with($with)->get()->sortBy(fn ($c) => $c->slot->starts_at)->values();

        // Who comes next: those of today, then the visits ahead.
        $coming = $arrivals->concat($mine()->where('status', Status::Confirmed->value)->whereNotIn('id', $arrivals->pluck('id'))
            ->visits()->whereHas('slot', fn ($q) => $q->where('starts_at', '>', now()))
            ->orderBy(OfferSlot::query()->select('starts_at')->whereColumn('offer_slots.id', 'collaborations.offer_slot_id'))
            ->with($with)->limit(self::COMING)->get())->take(self::COMING);
        $next = $coming->first();
        // As large as we have it.
        $photo = fn (Collaboration $c) => ($file = ImageCropService::largest($c->influencer->profile_image)) ? asset($file) : null;
        // Of those high up in the Club, others every day.
        $faces = ClubController::members($request->user())->whereNotNull('profile_image')->orderByDesc('status_rank')->orderByDesc('id')->limit(self::FACES * 4)->get()
            ->sortBy(fn (InfluencerProfile $p) => crc32($p->id.now()->toDateString()))->take(self::FACES)->map(fn (InfluencerProfile $p) => (string) $p->profileImageUrl())->values()->all();

        return response()->json([
            'business_name' => (string) $brand->business_name,
            'counts' => [
                'requests' => $toAnswer()->count(),
                'waiting' => $home['waiting'],
                'sent' => $home['sent'],
                'today' => $mine()->where('status', Status::Confirmed->value)->visitOn()->count(),
                'upcoming' => $mine()->where('status', Status::Confirmed->value)->visits()->count(),
                'to_approve' => $mine()->where('status', Status::Delivered->value)->count(),
                'live_invitations' => Offer::query()->bookable()->where('brand_profile_id', $brand->id)->where('status', 'active')->count(),
            ],
            'insights' => $this->insights($brand, $numbers = Plans::allows($brand, Feature::Numbers)),
            /** Whether the brand's plan includes the numbers in `insights`; without them only `top_invitations` is filled in. */
            'numbers' => $numbers,
            /** The brand's stars, once there are enough of them. */
            'rating' => Reputation::brandRating($brand)['label'],
            'next' => $next ? (new CollaborationResource($next))->resolve() : null,
            /** Their picture as large as we have it. (`next` is the first of `coming`: iPhone builds before 0.19.0 show it alone.) */
            'next_photo_url' => $next ? $photo($next) : null,
            'coming' => $coming->map(fn (Collaboration $c) => ['booking' => (new CollaborationResource($c))->resolve(), 'photo_url' => $photo($c)])->values()->all(),
            'club_faces' => $faces,
            'open' => $home['open']->map(fn (array $o) => ['booking' => (new CollaborationResource($o['booking']))->resolve(), 'kind' => (string) $o['kind'], 'word' => (string) $o['word']])->all(),
            'requests' => CollaborationResource::collection($requests)->resolve(),
            'arrivals' => CollaborationResource::collection($arrivals)->resolve(),
        ]);
    }

    /**
     * @return array{total_reach: int, approval_rate: int|null, response_minutes: int|null, requests_this_week: int, completed: int, top_invitations: list<array{code: string, title: string, cover_url: string|null, images: list<string>, requests: int}>}
     */
    private function insights(BrandProfile $brand, bool $numbers): array
    {
        $mine = fn () => Collaboration::query()->where('brand_profile_id', $brand->id);

        // Reach actually booked: each confirmed creator once, with their whole audience (every platform).
        $creators = $mine()->whereIn('status', Status::holdingValues())->distinct()->pluck('influencer_profile_id');
        $reach = $creators->isEmpty() ? 0 : (int) InfluencerSocial::query()->whereIn('influencer_profile_id', $creators)->sum('following_count');

        // Of the requests the brand itself decided, how many it accepted.
        $decisions = CollaborationEvent::query()
            ->whereIn('collaboration_id', $mine()->where('initiated_by', 'influencer')->select('id'))
            ->where('actor_user_id', $brand->user_id)
            ->whereIn('type', ['confirmed', 'declined'])
            ->pluck('type');
        $approvalRate = $decisions->isEmpty() ? null : (int) round($decisions->filter(fn ($t) => $t === 'confirmed')->count() / $decisions->count() * 100);

        // The three creators ask for most, the most requested first (user decision 2026-12-23).
        $asked = $mine()->select('offer_id', DB::raw('count(*) as n'))->groupBy('offer_id')->orderByDesc('n')->orderByDesc(DB::raw('max(id)'))->limit(3)->pluck('n', 'offer_id');
        $offers = Offer::query()->findMany($asked->keys())->keyBy('id');
        $top = $asked->map(fn ($n, $id) => [
            'code' => (string) $offers[$id]->code,
            'title' => (string) $offers[$id]->displayName(),
            'cover_url' => $offers[$id]->imageUrls()[0] ?? null,
            'images' => array_map(strval(...), array_values($offers[$id]->imageUrls())),
            'requests' => (int) $n,
        ])->values()->all();

        if (! $numbers) {
            return ['total_reach' => 0, 'approval_rate' => null, 'response_minutes' => null, 'requests_this_week' => 0, 'completed' => 0, 'top_invitations' => $top];
        }

        return [
            'total_reach' => $reach,
            'approval_rate' => $approvalRate,
            'response_minutes' => ($m = $brand->averageReplyMinutes()) === null ? null : (int) round($m),
            'requests_this_week' => $mine()->where('initiated_by', 'influencer')->where('created_at', '>=', now()->subDays(7))->count(),
            'completed' => $mine()->where('status', Status::Completed->value)->visits()->count(),
            'top_invitations' => $top,
        ];
    }
}
