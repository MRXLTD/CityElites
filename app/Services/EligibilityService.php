<?php

namespace App\Services;

use App\Domain\Collaboration\Reach;
use App\Domain\Collaboration\Reputation;
use App\Domain\Identity\Languages;
use App\Models\InfluencerProfile;
use App\Models\Offer;

/**
 * Who an invitation is for: the status, niches, languages and platforms the
 * brand chose (user decision 2026-12-30: no minimum of followers any more). The
 * one definition behind the lists and the request itself; `Reach` asks the
 * database the same question about everybody at once, and a test holds them together.
 */
class EligibilityService
{
    /** What counts about a creator, gathered once and not again for every invitation. @return array{niche_ids: list<int>, platforms: list<string>, languages: list<string>, rank: int} */
    public function inputsFor(?InfluencerProfile $profile): array
    {
        if (! $profile) {
            return ['niche_ids' => [], 'platforms' => [], 'languages' => [], 'rank' => 0];
        }

        return [
            'niche_ids' => $profile->niches()->pluck('content_niche_id')->map(fn ($id) => (int) $id)->all(),
            'platforms' => $profile->socials()->pluck('platform')->all(),
            'languages' => Languages::of($profile),
            /** Their status, as Reputation keeps it on the profile. */
            'rank' => (int) $profile->status_rank,
        ];
    }

    /** A brand may keep an invitation for a status and above (user decision 2026-12-25). */
    public function hasStatus(Offer $offer, array $inputs): bool
    {
        return $offer->min_status === null || (int) ($inputs['rank'] ?? 0) >= Reputation::rank($offer->min_status);
    }

    /** "By request": those who miss something else may still ask, if the brand lets them. */
    public function mayRequest(Offer $offer, array $inputs): bool
    {
        return $this->hasStatus($offer, $inputs) && ($offer->allow_ineligible_to_apply || $this->isEligible($offer, $inputs));
    }

    /** Load `niches` and `platforms` first. */
    public function isEligible(Offer $offer, array $inputs): bool
    {
        return $this->hasStatus($offer, $inputs) && $this->hasNiche($offer, $inputs) && $this->hasLanguage($offer, $inputs) && $this->hasPlatforms($offer, $inputs);
    }

    /** One niche in common; without niches it is for everybody. */
    private function hasNiche(Offer $offer, array $inputs): bool
    {
        return $offer->niches->isEmpty() || $offer->niches->pluck('content_niche_id')->intersect($inputs['niche_ids'])->isNotEmpty();
    }

    /** One language in common; who has not said counts for every language. */
    private function hasLanguage(Offer $offer, array $inputs): bool
    {
        return empty($offer->languages) || empty($inputs['languages']) || array_intersect($offer->languages, $inputs['languages']) !== [];
    }

    /** All the platforms its content is for; one of them for an invitation from before 0.20, which only listed some. */
    private function hasPlatforms(Offer $offer, array $inputs): bool
    {
        $asked = $offer->platforms->pluck('platform');

        return $asked->isEmpty() || ($offer->content === null ? $asked->intersect($inputs['platforms'])->isNotEmpty() : $asked->diff($inputs['platforms'])->isEmpty());
    }

    /**
     * What is missing. For the server and older iPhone builds: the apps never tell
     * a member why (user decision 2026-12-30). `followers` is no longer asked for.
     *
     * @return array{followers: array{ok: bool, need: int|null, have: int}, niche: array{ok: bool}, language: array{ok: bool}, platform: array{ok: bool, need: list<string>}, status: array{ok: bool, need: string|null}}
     */
    public function explain(Offer $offer, array $inputs): array
    {
        return [
            'followers' => ['ok' => true, 'need' => null, 'have' => 0],
            'niche' => ['ok' => $this->hasNiche($offer, $inputs)],
            'language' => ['ok' => $this->hasLanguage($offer, $inputs)],
            'platform' => ['ok' => $this->hasPlatforms($offer, $inputs), 'need' => $offer->platforms->pluck('platform')->values()->all()],
            'status' => ['ok' => $this->hasStatus($offer, $inputs), 'need' => $offer->min_status],
        ];
    }
}
