<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Up to five photos on a profile, an intro line and an About page, and a brand's own social accounts (user decisions 2026-12-26). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The first one is the main photo; the profile's own profile_image is always the same.
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('path');
            // The whole picture, for its member alone, and the part of it that is shown.
            $table->string('whole')->nullable();
            $table->json('frame')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });
        Schema::create('profile_abouts', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('intro', 100)->nullable();
            $table->json('answers')->nullable();
            $table->json('details')->nullable();
            $table->json('hours')->nullable();
            $table->json('links')->nullable();
            $table->string('more', 300)->nullable();
            $table->timestamps();
        });
        // Handles alone: nobody counts a brand's followers.
        Schema::table('brand_profiles', fn (Blueprint $table) => $table->json('socials')->nullable());
        foreach (['influencer_profiles', 'brand_profiles'] as $profiles) {
            DB::table('profile_photos')->insertUsing(
                ['user_id', 'position', 'path', 'created_at', 'updated_at'],
                DB::table($profiles)->whereNotNull('profile_image')->where('profile_image', '!=', '')->selectRaw('user_id, 0, profile_image, now(), now()'),
            );
        }
    }

    public function down(): void
    {
        Schema::table('brand_profiles', fn (Blueprint $table) => $table->dropColumn('socials'));
        Schema::dropIfExists('profile_abouts');
        Schema::dropIfExists('profile_photos');
    }
};
