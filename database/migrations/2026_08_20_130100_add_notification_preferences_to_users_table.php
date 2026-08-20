<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Independently toggleable — an in-app banner is
     * notifications_enabled, a chime is notification_sound_enabled;
     * either can be off while the other stays on. Both default true so
     * existing accounts keep getting notified exactly as before this
     * feature shipped, same "opt-out, not opt-in" default the theme
     * preferences columns already established.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notifications_enabled')->default(true)->after('accent_color');
            $table->boolean('notification_sound_enabled')->default(true)->after('notifications_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['notifications_enabled', 'notification_sound_enabled']);
        });
    }
};
