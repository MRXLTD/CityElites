<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recreates offer_platforms — dropped in the Sixth round when platforms
 * moved up to campaign_platforms, now moving back down since offers can
 * require different platforms from each other (same pivot-as-model
 * convention as every other such table in this app: campaign_platforms,
 * campaign_niches, influencer_content_niches, etc. — not belongsToMany).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_platforms', function (Blueprint $table) {
            $table->id();

            $table->foreignId('offer_id')
                ->constrained('offers')
                ->cascadeOnDelete();

            $table->string('platform', 20);

            $table->timestamps();

            $table->unique(['offer_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_platforms');
    }
};
