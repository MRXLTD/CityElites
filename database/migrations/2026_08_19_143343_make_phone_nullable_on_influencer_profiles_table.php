<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `phone` was NOT NULL from the original create_influencer_profiles_table
 * migration, back when the row was only ever created (via updateOrCreate)
 * at the END of the "About You" onboarding step, phone included in that
 * same submission. CreateNewUser::create() now creates an empty
 * InfluencerProfile row at registration (mirroring BrandProfile) so
 * InfluencerOnboardingController::uploadProfileImage() has something to
 * attach to even before "About You" is ever submitted — this column has
 * to allow null for that brief window. Still required at the
 * APPLICATION level by updateAboutYou()'s own validation before
 * onboarding can proceed past that step; this only loosens the DB
 * constraint, not the real business rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->string('phone', 32)->nullable(false)->change();
        });
    }
};
