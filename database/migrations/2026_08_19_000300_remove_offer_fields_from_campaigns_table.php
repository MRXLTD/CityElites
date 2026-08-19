<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runs after the backfill migration — every existing offer already has
 * its own copy of these values, so they can safely come off Campaign
 * now. Campaign keeps: name, description, feature_image, is_featured,
 * capacity_mode/total_slots, status, starts_at/ends_at, and its niches
 * (content_niches stay campaign-level — the shared theme across a
 * campaign's offers, not a per-offer concern the way collaboration
 * type/payment/reach requirements are).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn([
                'collaboration_type',
                'brand_brief',
                'payment_type',
                'cash_amount',
                'cash_description',
                'comped_description',
                'min_followers',
                'allow_ineligible_to_apply',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('collaboration_type', 20)->nullable();
            $table->text('brand_brief')->nullable();
            $table->string('payment_type', 20)->nullable();
            $table->decimal('cash_amount', 10, 2)->nullable();
            $table->text('cash_description')->nullable();
            $table->text('comped_description')->nullable();
            $table->unsignedInteger('min_followers')->nullable();
            $table->boolean('allow_ineligible_to_apply')->default(false);
        });
    }
};
