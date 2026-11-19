<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationEvent;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\BrandProfile;
use App\Models\InfluencerSocial;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DeskController extends Controller
{
    /**
     * Desk summary
     *
     * What needs the brand's attention now: requests to answer, today's
     * arrivals to check in, deliveries to approve; plus how the brand is
     * doing (the original dashboard's figures).
     *
     * @response array{business_name: string, counts: array{requests: int, today: int, upcoming: int, to_approve: int, live_invitations: int}, insights: array{total_reach: int, approval_rate: int|null, response_minutes: int|null, requests_this_week: int, completed: int, top_invitation: array{code: string, title: string, cover_url: string|null, requests: int}|null}, requests: CollaborationResource[], arrivals: CollaborationResource[]}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand, 403);

        $mine = fn () => Collaboration::query()->where('brand_profile_id', $brand->id);
        $with = ['offer.campaign', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location'];
        $today = [now()->startOfDay(), now()->endOfDay()];

        $requests = $mine()->where('status', Status::Requested->value)->with($with)->latest('id')->limit(5)->get();
        $arrivals = $mine()->where('status', Status::Confirmed->value)
            ->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', $today))
            ->with($with)->get()->sortBy(fn ($c) => $c->slot->starts_at)->values();

        return response()->json([
            'business_name' => (string) $brand->business_name,
            'counts' => [
                'requests' => $mine()->whereIn('status', [Status::Requested->value, Status::Waitlisted->value])->count(),
                'today' => $mine()->where('status', Status::Confirmed->value)->whereHas('slot', fn ($q) => $q->whereBetween('starts_at', $today))->count(),
                'upcoming' => $mine()->where('status', Status::Confirmed->value)->count(),
                'to_approve' => $mine()->where('status', Status::Delivered->value)->count(),
                'live_invitations' => Offer::query()->bookable()->whereHas('campaign', fn ($q) => $q->where('brand_profile_id', $brand->id)->where('status', 'active'))->count(),
            ],
            'insights' => $this->insights($brand),
            'requests' => CollaborationResource::collection($requests)->resolve(),
            'arrivals' => CollaborationResource::collection($arrivals)->resolve(),
        ]);
    }

    /**
     * @return array{total_reach: int, approval_rate: int|null, response_minutes: int|null, requests_this_week: int, completed: int, top_invitation: array{code: string, title: string, cover_url: string|null, requests: int}|null}
     */
    private function insights(BrandProfile $brand): array
    {
        $mine = fn () => Collaboration::query()->where('brand_profile_id', $brand->id);

        // Reach actually booked: each confirmed creator once, at their largest platform.
        $creators = $mine()->whereIn('status', Status::holdingValues())->distinct()->pluck('influencer_profile_id');
        $reach = $creators->isEmpty() ? 0 : (int) InfluencerSocial::query()->whereIn('influencer_profile_id', $creators)
            ->select('influencer_profile_id', DB::raw('MAX(following_count) as max_followers'))
            ->groupBy('influencer_profile_id')->get()->sum('max_followers');

        // Of the requests the brand itself decided, how many it accepted.
        $decisions = CollaborationEvent::query()
            ->whereIn('collaboration_id', $mine()->where('initiated_by', 'influencer')->select('id'))
            ->where('actor_user_id', $brand->user_id)
            ->whereIn('type', ['confirmed', 'declined'])
            ->pluck('type');
        $approvalRate = $decisions->isEmpty() ? null : (int) round($decisions->filter(fn ($t) => $t === 'confirmed')->count() / $decisions->count() * 100);

        $top = $mine()->select('offer_id', DB::raw('count(*) as n'))->groupBy('offer_id')->orderByDesc('n')->orderByDesc(DB::raw('max(id)'))->first();
        $topOffer = $top ? Offer::query()->with('campaign')->find($top->offer_id) : null;

        return [
            'total_reach' => $reach,
            'approval_rate' => $approvalRate,
            'response_minutes' => $this->responseMinutes($brand),
            'requests_this_week' => $mine()->where('initiated_by', 'influencer')->where('created_at', '>=', now()->subDays(7))->count(),
            'completed' => $mine()->where('status', Status::Completed->value)->count(),
            'top_invitation' => $topOffer ? [
                'code' => (string) $topOffer->code,
                'title' => (string) $topOffer->displayName(),
                'cover_url' => $topOffer->featureImageUrl() ?? $topOffer->campaign?->featureImageUrl(),
                'requests' => (int) $top->n,
            ] : null,
        ];
    }

    /**
     * The brand's average reply time in its threads, as the original app
     * measured it: from a creator's message (the first of a run) to the
     * brand's next message in that thread.
     */
    private function responseMinutes(BrandProfile $brand): ?int
    {
        $messages = DB::table('collab_messages')
            ->whereIn('collaboration_id', Collaboration::query()->where('brand_profile_id', $brand->id)->select('id'))
            ->whereNull('deleted_at')
            ->orderBy('collaboration_id')->orderBy('created_at')->orderBy('id')
            ->get(['collaboration_id', 'sender_user_id', 'created_at']);

        $minutes = [];
        foreach ($messages->groupBy('collaboration_id') as $thread) {
            $waitingSince = null;
            foreach ($thread as $m) {
                $at = Carbon::parse($m->created_at);
                if ((int) $m->sender_user_id === (int) $brand->user_id) {
                    if ($waitingSince !== null) {
                        $minutes[] = $waitingSince->diffInMinutes($at);
                        $waitingSince = null;
                    }
                } elseif ($waitingSince === null) {
                    $waitingSince = $at;
                }
            }
        }

        return $minutes === [] ? null : (int) round(array_sum($minutes) / count($minutes));
    }
}
