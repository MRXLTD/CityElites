<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Status;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CollaborationResource;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeskController extends Controller
{
    /**
     * Desk summary
     *
     * What needs the brand's attention now: requests to answer, today's
     * arrivals to check in, deliveries to approve.
     *
     * @response array{business_name: string, counts: array{requests: int, today: int, upcoming: int, to_approve: int, live_invitations: int}, requests: CollaborationResource[], arrivals: CollaborationResource[]}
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
            'requests' => CollaborationResource::collection($requests)->resolve(),
            'arrivals' => CollaborationResource::collection($arrivals)->resolve(),
        ]);
    }
}
