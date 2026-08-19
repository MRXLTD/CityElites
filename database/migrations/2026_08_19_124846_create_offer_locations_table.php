<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Only populated when the owning Offer's location_mode is 'specific' —
 * an offer in 'all' mode has no rows here at all, and resolves its
 * eligible locations dynamically from the brand's current location list
 * instead (see Offer::eligibleLocations()) so it automatically covers a
 * location the brand adds later. Same pivot-as-model convention as every
 * other such table in this app (offer_platforms, campaign_niches, etc.)
 * — not belongsToMany.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_locations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('offer_id')
                ->constrained('offers')
                ->cascadeOnDelete();

            $table->foreignId('brand_location_id')
                ->constrained('brand_locations')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['offer_id', 'brand_location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_locations');
    }
};
