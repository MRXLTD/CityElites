<?php

namespace App\Services;

use App\Domain\Collaboration\Reputation;
use App\Models\Campaign;
use App\Models\InfluencerProfile;
use App\Models\Offer;

/**
 * Shared between CampaignDiscoveryController (the "Show: Eligible/
 * Ineligible/All" filter and the eligible-offer-count badge on each
 * campaign card) and ApplicationController (the actual apply-time gate)
 * — both need the exact same eligibility definition, and having it
 * drift between two independent copies would be a real bug risk (e.g.
 * discovery says "eligible" but applying then rejects it).
 *
 * Eligibility is computed per-OFFER, not per-campaign, since the
 * Twenty-second-round rearchitecture (see CLAUDE.md) moved minimum
 * followers and required platforms down to Offer — different offers
 * within one campaign can have different reach/platform requirements.
 * Content niches stayed on Campaign (the shared theme across a
 * campaign's offers), so a niche match is still checked against the
 * campaign, not the offer.
 */
class CampaignEligibilityService
{
    /**
     * The influencer's own eligibility-relevant profile data, gathered
     * once per request rather than per-offer. following_count is
     * stored per social-platform row (each platform the influencer added
     * carries the same value, copied in from the onboarding wizard's
     * single shared follower-count slider — see InfluencerOnboarding
     * Controller::updateSocials()) — max() is a defensive aggregate
     * rather than assuming they're all identical.
     */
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
    public function mayRequest(Campaign $campaign, Offer $offer, array $inputs): bool
    {
        return $this->hasStatus($offer, $inputs) && ($offer->allow_ineligible_to_apply || $this->isEligible($campaign, $offer, $inputs));
    }

    /**
     * A specific offer is "eligible" for this influencer when all three
     * of its criteria pass: their follower count meets the OFFER's
     * minimum (if any), they have at least one niche in common with the
     * CAMPAIGN (niches are campaign-level), and at least one platform in
     * common with what the OFFER asks for — "any overlap" on niches/
     * platforms, not "influencer must cover every one listed".
     * `allow_ineligible_to_apply` doesn't affect this classification
     * itself — it's a separate concern about whether an ineligible
     * influencer is allowed to apply anyway (see ApplicationController::
     * store()), not about whether they're labeled eligible here.
     *
     * Requires $campaign->niches and $offer->platforms to already be
     * loaded (eager-load them before calling this in a loop).
     */
    public function isEligible(Campaign $campaign, Offer $offer, array $inputs): bool
    {
        // Reached on at least one of the platforms asked for (user decision 2026-12-25).
        $meetsFollowers = $offer->min_followers === null
            || $this->reachOn($offer, $inputs) >= $offer->min_followers;

        // An invitation without niches is for every creator (user decision 2026-12-25: they are an option now).
        $hasNicheMatch = $campaign->niches->isEmpty() || $campaign->niches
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
    public function explain(Campaign $campaign, Offer $offer, array $inputs): array
    {
        $needPlatforms = $offer->platforms->pluck('platform')->values()->all();

        return [
            'followers' => [
                'ok' => $offer->min_followers === null || $this->reachOn($offer, $inputs) >= $offer->min_followers,
                'need' => $offer->min_followers,
                'have' => $this->reachOn($offer, $inputs),
            ],
            'niche' => [
                'ok' => $campaign->niches->isEmpty() || $campaign->niches->pluck('content_niche_id')->intersect($inputs['niche_ids'])->isNotEmpty(),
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
