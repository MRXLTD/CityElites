<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\EarlyAccess;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\SuggestedCreators;
use App\Domain\Travel\Near;
use App\Domain\Trust\Blocks;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Services\CampaignEligibilityService;
use App\Support\Timezones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Whom a new invitation is news for: creators who meet what it asks for and live near one of its places, or will be there on one of its dates. */
final class InvitationMatch
{
    public const RELATIONS = ['campaign.brandProfile.locations', 'campaign.brandProfile.user', 'campaign.niches', 'platforms', 'locations.brandLocation', 'bookingSlots'];

    public function __construct(private readonly SuggestedCreators $creators, private readonly CampaignEligibilityService $eligibility) {}

    /** @return Collection<int, InfluencerProfile> */
    public function creators(Offer $offer): Collection
    {
        return $this->creators->fitting($offer)->filter(fn (InfluencerProfile $p) => Near::reaches($p, $offer))->values();
    }

    /** Online now, and published in the last days. @return Builder<Offer> */
    public static function published(int $days): Builder
    {
        return Offer::query()->openToCreators()->where('created_at', '>=', now()->subDays($days))->with(self::RELATIONS)->orderByDesc('id');
    }

    /**
     * @param  Collection<int, Offer>  $offers  with RELATIONS loaded
     * @return Collection<int, Offer> those that suit the creator, are open to them and that they have not been in touch about
     */
    public function suiting(InfluencerProfile $creator, Collection $offers): Collection
    {
        $inputs = $this->eligibility->inputsFor($creator);
        $blocked = Blocks::around($creator->user_id)->pluck('blocked_user_id')->all();
        $known = \App\Domain\Collaboration\Collaboration::query()->where('influencer_profile_id', $creator->id)->whereIn('offer_id', $offers->modelKeys())->pluck('offer_id')->all();

        return $offers->filter(fn (Offer $o) => ! in_array($o->id, $known, true) && ! in_array($o->campaign->brandProfile?->user_id, $blocked, true)
            && $this->eligibility->isEligible($o->campaign, $o, $inputs) && EarlyAccess::opensAt($o, self::status($creator)) === null && Near::reaches($creator, $o))->values();
    }

    /** A creator's status, as Reputation keeps it on the profile. */
    public static function status(InfluencerProfile $creator): string
    {
        return Reputation::STATUSES[(int) $creator->status_rank] ?? 'member';
    }

    /** The time zone of a creator's home city. */
    public static function timezone(InfluencerProfile $creator): string
    {
        $home = $creator->locations->sortBy('sort_order')->first()?->location;

        return $home?->latitude !== null ? Timezones::near((float) $home->latitude, (float) $home->longitude, $home->country_code) : 'UTC';
    }
}
