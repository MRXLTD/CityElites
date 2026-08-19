<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data migration: every existing Offer's new fields (added in the
 * previous migration) start null — this copies each one's PARENT
 * CAMPAIGN's current values in, so existing offers aren't left blank
 * once the "remove these fields from campaigns" migration runs after
 * this one. Uses plain DB:: queries rather than Eloquent models
 * deliberately — this only needs to run once, against whatever the
 * schema shape is at this exact point in migration history, and
 * shouldn't be coupled to the App\Models classes (which will have
 * already changed shape by the time anyone re-reads this file).
 */
return new class extends Migration
{
    public function up(): void
    {
        $campaigns = DB::table('campaigns')->get([
            'id',
            'collaboration_type',
            'brand_brief',
            'payment_type',
            'cash_amount',
            'cash_description',
            'comped_description',
            'min_followers',
            'allow_ineligible_to_apply',
            'feature_image',
        ]);

        foreach ($campaigns as $campaign) {
            DB::table('offers')
                ->where('campaign_id', $campaign->id)
                ->update([
                    'collaboration_type' => $campaign->collaboration_type,
                    'brand_brief' => $campaign->brand_brief,
                    'payment_type' => $campaign->payment_type,
                    'cash_amount' => $campaign->cash_amount,
                    'cash_description' => $campaign->cash_description,
                    'comped_description' => $campaign->comped_description,
                    'min_followers' => $campaign->min_followers,
                    'allow_ineligible_to_apply' => $campaign->allow_ineligible_to_apply,
                    // Every existing campaign's feature_image is itself
                    // required/always-set (CampaignController::store()'s
                    // own validation), so this always has a real value to
                    // copy — no existing offer is left without a cover.
                    'feature_image' => $campaign->feature_image,
                ]);

            $platforms = DB::table('campaign_platforms')
                ->where('campaign_id', $campaign->id)
                ->pluck('platform');

            $offerIds = DB::table('offers')
                ->where('campaign_id', $campaign->id)
                ->pluck('id');

            $now = now();

            foreach ($offerIds as $offerId) {
                foreach ($platforms as $platform) {
                    DB::table('offer_platforms')->insert([
                        'offer_id' => $offerId,
                        'platform' => $platform,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Nothing to reverse — the "down" of the migration that ADDED
        // these columns already clears the data by dropping them.
    }
};
