<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Domain\Travel\Near;
use App\Domain\Travel\Trip;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListInvitationsRequest;
use App\Http\Resources\Api\V1\InvitationResource;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class InvitationController extends Controller
{
    public function __construct(private readonly CampaignEligibilityService $eligibility) {}

    /**
     * List invitations
     *
     * Open invitations a creator can browse, each with the creator's own
     * eligibility (with reasons) and any collaboration they already have.
     * Higher statuses see new ones first; one that has yet to open to this
     * creator is left out. `trip` (one of their own): only what is open near
     * its city on its days, with those dates.
     */
    public function index(ListInvitationsRequest $request): AnonymousResourceCollection
    {
        $creator = $this->creator($request);
        $this->prepare($request, $creator);

        $trip = $request->filled('trip') ? $creator->trips()->with('location')->findOrFail($request->integer('trip')) : null;

        $query = EarlyAccess::scope(Offer::query()->openToCreators($request->user()->id), $this->status())
            ->with($this->relations($trip))
            ->when($trip, fn ($q) => $this->onTrip($q, $trip))
            ->when($request->string('q')->isNotEmpty(), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w
                    ->where('name', 'ilike', $term)
                    ->orWhereHas('campaign', fn ($c) => $c->where('name', 'ilike', $term)
                        ->orWhereHas('brandProfile', fn ($b) => $b->where('business_name', 'ilike', $term))));
            });

        $request->string('sort')->toString() === 'soonest'
            ? $query->orderBy('visit_window_end')
            : $query->orderByDesc('id');

        $offers = $query->limit(200)->get();
        $inputs = request()->attributes->get('eligibility_inputs');
        $mine = $this->mineByOffer($creator, $offers->pluck('id'));
        request()->attributes->set('collaborations_by_offer', $mine);

        if ($request->boolean('eligible')) {
            $offers = $offers->filter(fn (Offer $o) => $this->eligibility->isEligible($o->campaign, $o, $inputs))->values();
        }

        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));
        $page = max(1, (int) $request->integer('page', 1));
        $paged = new LengthAwarePaginator(
            $offers->forPage($page, $perPage)->values(),
            $offers->count(),
            $perPage,
            $page,
            ['path' => $request->url()],
        );

        return InvitationResource::collection($paged);
    }

    /**
     * Show an invitation
     */
    public function show(Request $request, Offer $offer): InvitationResource
    {
        $creator = $this->creator($request);
        $this->prepare($request, $creator);

        abort_if(Blocks::between($request->user()->id, $offer->campaign->brandProfile?->user_id), 404);
        abort_unless($offer->isBookable() && $offer->campaign()->where('status', 'active')->whereHas('brandProfile.user', fn ($u) => $u->whereNull('suspended_at'))->exists(), 404);

        $offer->load($this->relations());
        request()->attributes->set('collaborations_by_offer', $this->mineByOffer($creator, collect([$offer->id])));

        return new InvitationResource($offer);
    }

    /**
     * Similar invitations
     *
     * Up to three others with a free place that suit the creator, for when this
     * one is full or has come to nothing (declined, expired): near the same
     * places and about the same things first, then the newest.
     */
    public function similar(Request $request, Offer $offer): AnonymousResourceCollection
    {
        $creator = $this->creator($request);
        $this->prepare($request, $creator);
        $inputs = request()->attributes->get('eligibility_inputs');
        $offer->loadMissing('campaign.niches', 'campaign.brandProfile.locations', 'locations.brandLocation');
        $niches = $offer->campaign->niches->pluck('content_niche_id');
        $places = $offer->eligibleLocations();

        $found = EarlyAccess::scope(Offer::query()->openToCreators($request->user()->id), $this->status())->whereKeyNot($offer->id)
            ->whereDoesntHave('collaborations', fn ($c) => $c->where('influencer_profile_id', $creator->id))
            ->with($this->relations())->orderByDesc('id')->limit(200)->get()
            ->filter(fn (Offer $o) => $this->eligibility->isEligible($o->campaign, $o, $inputs)
                && $o->bookingSlots->contains(fn (OfferSlot $s) => $s->capacity > (int) $s->getAttribute('held_count')))
            ->sortByDesc(fn (Offer $o) => (Near::any($o->eligibleLocations(), $places, (int) config('notices.near_km')) ? 2 : 0)
                + ($o->campaign->niches->pluck('content_niche_id')->intersect($niches)->isNotEmpty() ? 1 : 0))
            ->take(3)->values();
        request()->attributes->set('collaborations_by_offer', collect());

        return InvitationResource::collection($found);
    }

    /** Near the city of a trip, with a date on its days. */
    private function onTrip(Builder $query, Trip $trip): void
    {
        $near = fn ($q) => Near::where($q, 'brand_locations.latitude', 'brand_locations.longitude', [$trip->location], (int) config('notices.near_km'));
        $query->where(fn (Builder $w) => $w
            ->where(fn (Builder $all) => $all->where('offers.location_mode', 'all')->whereHas('campaign.brandProfile.locations', $near))
            ->orWhere(fn (Builder $some) => $some->where('offers.location_mode', '!=', 'all')->whereHas('locations.brandLocation', $near)))
            ->whereHas('bookingSlots', fn ($s) => $this->openSlots($s, $trip));
    }

    /** Dates that can still be asked for; for a trip only those on its days. */
    private function openSlots(mixed $slots, ?Trip $trip = null): mixed
    {
        return $slots->where('is_blackout', false)->where('starts_at', '>', now())
            ->when($trip, fn ($q) => $q->where('starts_at', '>=', $trip->starts_on->copy()->startOfDay())->where('starts_at', '<', $trip->ends_on->copy()->addDay()->startOfDay()));
    }

    /** The creator's status, as it was just worked out. */
    private function status(): string
    {
        return Reputation::STATUSES[(int) (request()->attributes->get('eligibility_inputs')['rank'] ?? 0)];
    }

    private function creator(Request $request): InfluencerProfile
    {
        $profile = $request->user()?->account_type === 'influencer' ? $request->user()->influencerProfile : null;
        abort_unless($profile, 403, 'Only creators can browse invitations.');

        return $profile;
    }

    private function prepare(Request $request, InfluencerProfile $creator): void
    {
        // Their status, worked out afresh: it decides what they see and when.
        Reputation::forCreator($creator);
        // The resources read the app's current request, which is not the injected FormRequest clone.
        request()->attributes->set('eligibility_inputs', $this->eligibility->inputsFor($creator));
    }

    /** @return array<int|string, mixed> */
    private function relations(?Trip $trip = null): array
    {
        return [
            'campaign.brandProfile.locations',
            'campaign.niches.contentNiche',
            'platforms',
            'locations.brandLocation',
            'bookingSlots' => fn ($q) => $this->openSlots($q, $trip)
                ->withCount(['collaborations as held_count' => fn ($c) => $c->whereIn('status', Status::holdingValues())])
                ->orderBy('starts_at'),
        ];
    }

    private function mineByOffer(InfluencerProfile $creator, $offerIds)
    {
        return Collaboration::query()
            ->where('influencer_profile_id', $creator->id)
            ->whereIn('offer_id', $offerIds)
            ->orderBy('id')
            ->get()
            ->keyBy('offer_id');
    }
}
