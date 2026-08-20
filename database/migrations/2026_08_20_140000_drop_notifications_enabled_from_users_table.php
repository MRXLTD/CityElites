<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banner notifications (the thing this preference gated) were built and
 * then scrapped the same day by explicit request — never shipped to
 * real users in a working state, nothing left references this column
 * afterward, so it's dropped outright rather than left inert.
 * notification_sound_enabled (the chat-chime preference) stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notifications_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notifications_enabled')->default(true)->after('accent_color');
        });
    }
};
