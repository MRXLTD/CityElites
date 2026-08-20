<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The date the influencer picked (range-offer self-apply) or the
     * brand suggested (proactive invite, any offer shape) at application/
     * invite time — NOT a pre-accept Visit row. Null for a self-apply to
     * a specific-date offer (nothing to pick, see Offer::isSpecificDate())
     * and for any application created before this column existed. Read
     * by Visit::autoScheduleIfDateKnown() to auto-confirm the first date
     * straight to a scheduled Visit on acceptance.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->date('proposed_visit_date')->nullable()->after('offer_location_id');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('proposed_visit_date');
        });
    }
};
