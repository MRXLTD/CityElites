<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perks by status, places for tonight, trips, saved creators, deliveries of
 * several links and pictures, and our own statistics (user decisions 2026-12-25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            /** Their status as a number (Reputation::STATUSES), to sort and filter by; kept by Reputation. */
            $table->unsignedSmallInteger('status_rank')->default(0)->index();
        });
        DB::statement("UPDATE influencer_profiles SET status_rank = CASE status_override WHEN 'insider' THEN 1 WHEN 'club' THEN 2 WHEN 'city_elite' THEN 3 ELSE 0 END WHERE status_override IS NOT NULL");

        Schema::table('offers', function (Blueprint $table) {
            /** Only this status and above can ask (null: everyone). */
            $table->string('min_status', 20)->nullable();
            /** Something more for this status and above: guests, words, or both. */
            $table->string('extra_status', 20)->nullable();
            $table->unsignedSmallInteger('extra_guests')->default(0);
            $table->string('extra_details', 300)->nullable();
        });

        Schema::table('offer_slots', function (Blueprint $table) {
            /** Offered for the same day and told to creators nearby; it has one place, and is booked at once. */
            $table->boolean('tonight')->default(false);
            $table->foreignId('brand_location_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('saved_creators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('influencer_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['brand_profile_id', 'influencer_profile_id']);
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('influencer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->timestamps();
        });

        // What a creator hands in: links and pictures. A picture waits here (without sent_at) until they do.
        Schema::create('delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collaboration_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('url', 500)->nullable();
            $table->string('path')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
        DB::statement("INSERT INTO delivery_items (collaboration_id, kind, url, sent_at, created_at, updated_at)
            SELECT id, 'link', delivery_url, delivered_at, delivered_at, delivered_at FROM collaborations WHERE delivery_url IS NOT NULL AND delivery_url <> '' AND delivered_at IS NOT NULL");

        // Our own statistics: on which days a member used the app, and how often the site was opened.
        Schema::create('member_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day')->index();
            $table->primary(['user_id', 'day']);
        });
        Schema::create('site_days', function (Blueprint $table) {
            $table->date('day');
            $table->string('kind', 20);
            $table->unsignedInteger('count')->default(0);
            $table->primary(['day', 'kind']);
        });
    }

    public function down(): void
    {
        foreach (['site_days', 'member_days', 'delivery_items', 'trips', 'saved_creators'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('offer_slots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_location_id');
            $table->dropColumn('tonight');
        });
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['min_status', 'extra_status', 'extra_guests', 'extra_details']));
        Schema::table('influencer_profiles', fn (Blueprint $table) => $table->dropColumn('status_rank'));
    }
};
