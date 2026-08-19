<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            // Same "storage/{dir}/{uuid}.webp" upload-and-crop pipeline
            // as the brand side (BrandProfile::profile_image) — its own
            // "influencers" directory, see InfluencerOnboardingController::
            // uploadProfileImage(). Nullable for the same reason: there's
            // a window between account creation and onboarding
            // completion where it's legitimately still null.
            $table->string('profile_image')->nullable()->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->dropColumn('profile_image');
        });
    }
};
