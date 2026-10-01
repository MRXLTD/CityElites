<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // Set only while a pending proposal (status 'proposed') is a
            // RESCHEDULE of an already-confirmed date, not a first-time
            // proposal — doubles as both "is this a reschedule request"
            // (non-null) and "what to revert to if the other party
            // declines it" (VisitController::declineReschedule()).
            // Cleared once the proposal resolves either way (accepted,
            // declined, or cancelled).
            $table->date('previous_scheduled_date')->nullable()->after('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('previous_scheduled_date');
        });
    }
};
