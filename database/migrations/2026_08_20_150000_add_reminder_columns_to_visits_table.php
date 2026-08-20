<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // Idempotency guards for the daily visits:send-reminders
            // command — without these, a scheduled visit still sitting at
            // 'scheduled' would get re-notified every single day the
            // command runs, not just once the day before/the day of.
            $table->timestamp('reminder_sent_at')->nullable()->after('code_expires_at');
            $table->timestamp('ready_notified_at')->nullable()->after('reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn(['reminder_sent_at', 'ready_notified_at']);
        });
    }
};
