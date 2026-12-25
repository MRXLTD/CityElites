<?php

namespace App\Domain\Collaboration;

use App\Domain\Trust\Blocks;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Creators a brand could invite to an invitation (user decision 2026-12-25): those who fit it, the best known first. */
final class SuggestedCreators
{
    public const LIMIT = 10;

    public function __construct(private readonly CampaignEligibilityService $eligibility) {}

    /** @return list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}> */
    public function for(Offer $offer): array
    {
        $creators = $this->fitting($offer, 200);
        $cities = $offer->eligibleLocations()->pluck('city')->filter()->map(fn ($c) => mb_strtolower((string) $c))->unique();

        return $creators
            ->map(function (InfluencerProfile $p) use ($cities) {
                $standing = Reputation::forCreator($p);
                $places = $p->locations->map(fn ($l) => (string) $l->location?->name)->filter();

                return [
                    'near' => $places->contains(fn (string $c) => $cities->contains(mb_strtolower($c))) ? 1 : 0,
                    'rank' => (int) array_search($standing['status'], Reputation::STATUSES, true),
                    'row' => [
                        'code' => (string) $p->user->code,
                        'username' => (string) $p->user->username,
                        'name' => (string) ($p->known_as ?: $p->user->name),
                        'image_url' => $p->profileImageUrl(),
                        'city' => $places->first(),
                        'niches' => $p->niches->map(fn ($n) => (string) $n->contentNiche?->name)->filter()->values()->all(),
                        'audience' => (int) $p->audience(),
                        'badge' => $standing['badge'] ? ['tier' => (string) $standing['badge']['tier'], 'label' => (string) $standing['badge']['label']] : null,
                    ],
                ];
            })
            ->sortBy([['near', 'desc'], ['rank', 'desc'], fn ($a, $b) => $b['row']['audience'] <=> $a['row']['audience']])
            ->take(self::LIMIT)->pluck('row')->values()->all();
    }

    /**
     * Active creators who meet everything the invitation asks for and have not been in touch about it.
     *
     * @return Collection<int, InfluencerProfile>
     */
    public function fitting(Offer $offer, ?int $limit = null): Collection
    {
        $offer->loadMissing('campaign.niches', 'campaign.brandProfile.locations', 'platforms', 'locations.brandLocation');

        return InfluencerProfile::query()->whereNotNull('profile_completed_at')
            ->whereHas('user', fn (Builder $u) => $u->where('account_type', 'influencer')->where('account_status', '>=', 2)->whereNull('suspended_at')->whereNull('paused_at'))
            ->whereNotIn('user_id', Blocks::around($offer->campaign->brandProfile?->user_id))
            ->when($offer->campaign->niches->isNotEmpty(), fn (Builder $q) => $q->whereHas('niches', fn (Builder $n) => $n->whereIn('content_niche_id', $offer->campaign->niches->pluck('content_niche_id'))))
            ->whereHas('socials', fn (Builder $s) => $s->whereIn('platform', $offer->platforms->pluck('platform'))
                ->when($offer->min_followers !== null, fn (Builder $q) => $q->where('following_count', '>=', $offer->min_followers)))
            ->whereNotIn('id', Collaboration::query()->where('offer_id', $offer->id)->select('influencer_profile_id'))
            ->with(['user', 'socials', 'niches.contentNiche', 'locations' => fn ($l) => $l->with('location')->orderBy('sort_order')])
            ->when($limit !== null, fn (Builder $q) => $q->limit($limit))->get()
            ->filter(fn (InfluencerProfile $p) => $this->eligibility->isEligible($offer->campaign, $offer, $this->eligibility->inputsFor($p)))->values();
    }
}
