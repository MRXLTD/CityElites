<?php

namespace App\Domain\Collaboration;

use App\Models\BrandLocation;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Creators a brand could invite to an invitation (user decision 2026-12-25): those who fit it, the best known first. */
final class SuggestedCreators
{
    public const LIMIT = 10;

    /** @return list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}> */
    public function for(Offer $offer): array
    {
        return $this->rows($this->fitting($offer, 200), $offer->eligibleLocations());
    }

    /**
     * For an invitation the brand is still writing.
     *
     * @param  Collection<int, BrandLocation>  $places
     * @return list<array{code: string, username: string, name: string, image_url: string|null, city: string|null, niches: list<string>, audience: int, badge: array{tier: string, label: string}|null}>
     */
    public function forDraft(Reach $reach, Collection $places): array
    {
        return $this->rows($this->load($reach->creators())->limit(200)->get(), $places);
    }

    /** @param Collection<int, InfluencerProfile> $creators @param Collection<int, BrandLocation> $places */
    private function rows(Collection $creators, Collection $places): array
    {
        return $creators
            ->map(function (InfluencerProfile $p) use ($places) {
                $standing = Reputation::forCreator($p);
                $cities = $p->locations->map(fn ($l) => (string) $l->location?->name)->filter();

                return [
                    'near' => $places->isEmpty() || Near::any($p->locations->pluck('location'), $places, (int) config('notices.near_km')) ? 1 : 0,
                    'rank' => (int) array_search($standing['status'], Reputation::STATUSES, true),
                    'row' => [
                        'code' => (string) $p->user->code,
                        'username' => (string) $p->user->username,
                        'name' => (string) ($p->known_as ?: $p->user->name),
                        'image_url' => $p->profileImageUrl(),
                        'city' => $cities->first(),
                        'niches' => $p->niches->map(fn ($n) => (string) $n->contentNiche?->label())->filter()->values()->all(),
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
        return $this->load(Reach::of($offer)->creators())
            ->whereNotIn('id', Collaboration::query()->where('offer_id', $offer->id)->select('influencer_profile_id'))
            ->when($limit !== null, fn (Builder $q) => $q->limit($limit))->get();
    }

    /** @param Builder<InfluencerProfile> $creators @return Builder<InfluencerProfile> */
    private function load(Builder $creators): Builder
    {
        return $creators->with(['user', 'socials', 'niches.contentNiche', 'locations' => fn ($l) => $l->with('location')->orderBy('sort_order')])->orderByDesc('status_rank')->orderBy('id');
    }
}
