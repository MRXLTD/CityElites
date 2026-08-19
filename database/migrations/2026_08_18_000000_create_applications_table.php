<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->foreignId('campaign_id')
                ->constrained('campaigns')
                ->cascadeOnDelete();

            // The specific bookable date the influencer picked — a
            // campaign can offer several (Offer = one bookable date-slot,
            // see the Sixth-round rearchitecture in CLAUDE.md), an
            // application is always for exactly one of them.
            $table->foreignId('offer_id')
                ->constrained('offers')
                ->cascadeOnDelete();

            $table->text('message')->nullable();

            // pending|accepted|rejected (settled on "rejected" over
            // "declined" once the influencer-facing Offers page needed a
            // real term — nothing writes anything but 'pending' yet, so
            // this was free to pick cleanly) — brand-side review/accept/
            // reject isn't built yet (see CLAUDE.md's "Not started
            // yet"), but every application needs a status from day one.
            // "Expired" (a 4th status the Offers page shows) is NOT
            // stored here — it's derived at read time from a still-
            // 'pending' application whose offer's visit window has
            // passed (see ApplicationController::index()), since this
            // app has no scheduled job to flip statuses over time.
            $table->string('status', 20)->default('pending');

            $table->timestamps();

            // One application per influencer per campaign — applying
            // picks a single date as part of that one application,
            // rather than allowing several independent applications to
            // the same campaign.
            $table->unique(['influencer_profile_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
