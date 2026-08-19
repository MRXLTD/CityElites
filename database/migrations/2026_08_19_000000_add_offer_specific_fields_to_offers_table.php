<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reverses part of the Sixth-round consolidation (CLAUDE.md) — moves
 * collaboration type, payment, eligibility (min_followers — niches stay
 * on Campaign, they're the shared theme, not a per-offer concern), and
 * a cover image back down to Offer, so different offers within one
 * campaign can genuinely differ (e.g. a "three-course dinner + IG
 * Story" offer vs. a "wine tasting + TikTok Reel" offer under the same
 * restaurant campaign). Nullable here at the DB level even though the
 * app layer requires them for new offers — existing offers need a data
 * migration (see the next migration) to backfill from their parent
 * campaign before these could be non-null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('collaboration_type', 20)->nullable()->after('campaign_id');
            $table->text('brand_brief')->nullable()->after('collaboration_type');
            $table->string('payment_type', 20)->nullable()->after('brand_brief');
            $table->decimal('cash_amount', 10, 2)->nullable()->after('payment_type');
            $table->text('cash_description')->nullable()->after('cash_amount');
            $table->text('comped_description')->nullable()->after('cash_description');
            $table->unsignedInteger('min_followers')->nullable()->after('comped_description');
            $table->boolean('allow_ineligible_to_apply')->default(false)->after('min_followers');
            $table->string('feature_image')->nullable()->after('allow_ineligible_to_apply');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn([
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
        });
    }
};
