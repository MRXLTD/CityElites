<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            // "storage/brands/{uuid}.webp" — same GD crop-to-webp pipeline
            // as campaign/offer cover images (see CampaignController::
            // uploadCoverImage()), just a square output and its own
            // directory. Nullable: mandatory for onboarding COMPLETION
            // (enforced in BrandOnboardingController::complete()), not at
            // the DB level — there's a window between account creation and
            // onboarding completion where it's legitimately still null.
            $table->string('profile_image')->nullable()->after('business_name');
        });
    }

    public function down(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->dropColumn('profile_image');
        });
    }
};
