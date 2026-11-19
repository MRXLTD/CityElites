<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking reminders (collaborations:send-reminders): when each nudge went
 * out, so a run never repeats one. A new date clears both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collaborations', function (Blueprint $t) {
            $t->timestamp('reminder_sent_at')->nullable();
            $t->timestamp('day_of_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collaborations', function (Blueprint $t) {
            $t->dropColumn(['reminder_sent_at', 'day_of_notified_at']);
        });
    }
};
