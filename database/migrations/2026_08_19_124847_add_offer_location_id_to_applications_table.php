<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            // Which of the offer's eligible locations the influencer will
            // actually visit — resolved automatically when the offer only
            // has one, chosen explicitly by the influencer when it has
            // several (ApplicationController::store()). nullOnDelete
            // rather than restrict/cascade: BrandOnboardingController
            // already refuses to delete a location that's still
            // referenced by any offer_locations row or application, so
            // this only ever fires for a genuinely orphaned historical
            // record, and null is a safe, non-destructive fallback for
            // that edge case rather than losing the whole application.
            $table->foreignId('offer_location_id')
                ->nullable()
                ->after('offer_id')
                ->constrained('brand_locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_location_id');
        });
    }
};
