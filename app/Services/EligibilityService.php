<?php

namespace App\Services;

use App\Domain\Collaboration\Reputation;
use App\Models\InfluencerProfile;
use App\Models\Offer;

/**
 * Who an invitation is for: the one definition behind the lists, the request
 * itself, the suggestions and the alerts.
 */
class EligibilityService
{
    /** What counts about a creator, gathered once and not again for every invitation. */
    public function inputsFor(?InfluencerProfile $profile): array
    {
        if (!$profile) {
            return ['niche_ids' => [], 'platforms' => [], 'followers' => 0, 'reach' => [], 'rank' => 0];
        }

        return [
            'niche_ids' => $profile->niches()->pluck('content_niche_id')->all(),
            'platforms' => $profile->socials()->pluck('platform')->all(),
            'followers' => (int) ($profile->socials()->max('following_count') ?? 0),
            /** Followers on each platform: an invitation looks only at those it asks for. */
            'reach' => $profile->socials()->pluck('following_count', 'platform')->map(fn ($n) => (int) $n)->all(),
            /** Their status, as Reputation keeps it on the profile. */
            'rank' => (int) $profile->status_rank,
        ];
    }

    /** A brand may keep an invitation for a status and above (user decision 2026-12-25). */
    public function hasStatus(Offer $offer, array $inputs): bool
    {
        return $offer->min_status === null || (int) ($inputs['rank'] ?? 0) >= Reputation::rank($offer->min_status);
    }

    /** "On request": those who miss something else may still ask, if the brand lets them. */
    public function mayRequest(Offer $offer, array $inputs): bool
    {
        return $this->hasStatus($offer, $inputs) && ($offer->allow_ineligible_to_apply || $this->isEligible($offer, $inputs));
    }

    /**
     * The followers, the niches, the platforms and the status it asks for: any
     * overlap of niches and platforms is enough. Whether others may still ask
     * ("on request") is `mayRequest`. Load `niches` and `platforms` first.
     */
    public function isEligible(Offer $offer, array $inputs): bool
    {
        // Reached on at least one of the platforms asked for (user decision 2026-12-25).
        $meetsFollowers = $offer->min_followers === null
            || $this->reachOn($offer, $inputs) >= $offer->min_followers;

        // An invitation without niches is for every creator (user decision 2026-12-25: they are an option now).
        $hasNicheMatch = $offer->niches->isEmpty() || $offer->niches
            ->pluck('content_niche_id')
            ->intersect($inputs['niche_ids'])
            ->isNotEmpty();

        $hasPlatformMatch = $offer->platforms
            ->pluck('platform')
            ->intersect($inputs['platforms'])
            ->isNotEmpty();

        return $meetsFollowers && $hasNicheMatch && $hasPlatformMatch && $this->hasStatus($offer, $inputs);
    }

    /** The creator's largest following among the platforms the offer asks for (all of theirs when it names none). */
    private function reachOn(Offer $offer, array $inputs): int
    {
        $asked = $offer->platforms->pluck('platform');
        $reach = collect($inputs['reach'] ?? []);

        return (int) ($asked->isEmpty() ? $reach : $reach->only($asked->all()))->max();
    }

    /**
     * Why an offer is or is not eligible, for showing the creator what they
     * need ("You need 1,400 more followers") instead of a bare yes or no.
     * Same criteria as isEligible(); keep them in sync.
     *
     * @return array{followers: array{ok: bool, need: int|null, have: int}, niche: array{ok: bool}, platform: array{ok: bool, need: list<string>}, status: array{ok: bool, need: string|null}}
     */
    public function explain(Offer $offer, array $inputs): array
    {
        $needPlatforms = $offer->platforms->pluck('platform')->values()->all();

        return [
            'followers' => [
                'ok' => $offer->min_followers === null || $this->reachOn($offer, $inputs) >= $offer->min_followers,
                'need' => $offer->min_followers,
                'have' => $this->reachOn($offer, $inputs),
            ],
            'niche' => [
                'ok' => $offer->niches->isEmpty() || $offer->niches->pluck('content_niche_id')->intersect($inputs['niche_ids'])->isNotEmpty(),
            ],
            'platform' => [
                'ok' => collect($needPlatforms)->intersect($inputs['platforms'])->isNotEmpty(),
                'need' => $needPlatforms,
            ],
            'status' => [
                'ok' => $this->hasStatus($offer, $inputs),
                'need' => $offer->min_status,
            ],
        ];
    }
}
