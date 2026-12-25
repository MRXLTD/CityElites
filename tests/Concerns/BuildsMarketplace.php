<?php

namespace Tests\Concerns;

use App\Domain\Membership\Setup;
use App\Models\Application;
use App\Models\BrandLocation;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Minimal, fully-onboarded fixtures that pass every middleware layer
 * (email.verified, profile.completed incl. username_selected_at), so tests
 * can drive the real HTTP routes instead of calling controllers directly.
 * forceFill() on purpose — account_status/profile_completed_at are
 * deliberately not mass-assignable in the app itself.
 */
trait BuildsMarketplace
{
    protected function makeUser(string $type, array $attributes = []): User
    {
        $user = new User;
        $user->forceFill(array_merge([
            'name' => ucfirst($type).' '.Str::random(5),
            'username' => $type.'-'.Str::lower(Str::random(8)),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => bcrypt('password'),
            'account_type' => $type,
            'account_status' => 2,
            'username_selected_at' => now(),
            'password_set_at' => now(),
            // Through the first setup, whatever the test fills in or leaves out.
            'setup_done' => match ($type) {
                'influencer' => Setup::CREATOR,
                'brand' => Setup::BRAND,
                default => null,
            },
            'setup_completed_at' => now(),
        ], $attributes))->save();

        return $user;
    }

    protected function makeBrand(): BrandProfile
    {
        $user = $this->makeUser('brand');

        $brand = BrandProfile::forceCreate([
            'user_id' => $user->id,
            'business_name' => 'Brand '.Str::random(4),
            'profile_completed_at' => now(),
            'approved_at' => now(),
        ]);

        BrandLocation::forceCreate([
            'brand_profile_id' => $brand->id,
            'formatted_address' => '1 Test Street',
            'latitude' => 51.5,
            'longitude' => -0.12,
        ]);

        return $brand->fresh();
    }

    protected function makeInfluencer(int $followers = 50000): InfluencerProfile
    {
        $user = $this->makeUser('influencer');

        $profile = InfluencerProfile::forceCreate([
            'user_id' => $user->id,
            'known_as' => 'Influencer '.Str::random(4),
            'phone' => '+440000000000',
            'profile_completed_at' => now(),
        ]);

        $profile->socials()->forceCreate([
            'platform' => 'instagram',
            'username' => 'ig'.Str::lower(Str::random(6)),
            'following_count' => $followers,
        ]);

        return $profile->fresh();
    }

    /**
     * An active campaign with one offer. Window defaults to a 2-week range
     * starting tomorrow; pass ['visit_window_start' => ..., 'visit_window_end'
     * => ...] for a specific-date or already-ended offer.
     */
    protected function makeOffer(BrandProfile $brand, array $offerAttributes = [], array $campaignAttributes = []): Offer
    {
        $campaign = Campaign::forceCreate(array_merge([
            'brand_profile_id' => $brand->id,
            'name' => 'Campaign '.Str::random(4),
            'description' => str_repeat('A fine description. ', 3),
            'capacity_mode' => 'offer',
            'status' => 'active',
        ], $campaignAttributes));

        return Offer::forceCreate(array_merge([
            'campaign_id' => $campaign->id,
            'collaboration_type' => 'review',
            'payment_type' => 'experience',
            'rewards' => [['type' => 'experience', 'details' => str_repeat('Dinner for two. ', 3)]],
            'min_followers' => 2000,
            'allow_ineligible_to_apply' => true,
            'slots' => 5,
            'guests_allowed' => 1,
            'location_mode' => 'all',
            'visit_window_start' => now()->addDay()->toDateString(),
            'visit_window_end' => now()->addDays(14)->toDateString(),
        ], $offerAttributes))->fresh();
    }

    protected function makeApplication(Offer $offer, InfluencerProfile $influencer, array $attributes = []): Application
    {
        $application = Application::forceCreate(array_merge([
            'influencer_profile_id' => $influencer->id,
            'campaign_id' => $offer->campaign_id,
            'offer_id' => $offer->id,
            'offer_location_id' => $offer->campaign->brandProfile->locations()->first()->id,
            'status' => 'pending',
            'initiated_by' => 'influencer',
        ], $attributes));

        Conversation::findOrCreateForApplication($application);

        return $application->fresh();
    }

    protected function brandUser(Offer $offer): User
    {
        return $offer->campaign->brandProfile->user;
    }
}
