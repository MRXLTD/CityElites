<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * campaign_platforms already had its data copied into offer_platforms
 * per-offer by the backfill migration — platforms are a per-offer
 * requirement now (an offer might need Instagram, another TikTok, under
 * the same campaign), not a campaign-level one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('campaign_platforms');
    }

    public function down(): void
    {
        Schema::create('campaign_platforms', function ($table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->timestamps();
            $table->unique(['campaign_id', 'platform']);
        });
    }
};
