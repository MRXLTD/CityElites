<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Named app_notifications, not notifications — Laravel's own
        // Notifiable trait (already `use`d on User for Fortify's mail
        // notifications) reserves the `notifications` table/relation
        // name for its own polymorphic DatabaseNotification schema,
        // which this is not. Same "App" prefix this codebase already
        // uses whenever it builds its own version of something the
        // framework/vendor also has a name for (AppToast alongside
        // Bootstrap's own toast concept, app-theme.js, etc.).
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Plain string, not an enum — same convention as
            // messages.event_type (see Message model/its own migration)
            // rather than a DB-level enum that's painful to extend on
            // Postgres. NotificationController/app-notifications.js both
            // switch on this to pick an icon, category label, chime
            // file, and the "already looking at it" suppression rule.
            $table->string('type');

            $table->string('title');
            $table->text('body')->nullable();

            // Where a click/tap on the banner navigates — a relative
            // app path (e.g. "/chats/42", "/offers"), not stored as a
            // route name, so the client can just assign it to
            // window.location / Turbo.visit directly with no server
            // round-trip to resolve it.
            $table->string('url')->nullable();

            // Snapshot of the OTHER party's profile picture at the
            // moment this notification was created — deliberately not
            // re-resolved live from the relation each time, same
            // "point-in-time fact, not a live join" reasoning as
            // applications.message/event_subtitle already established
            // elsewhere in this schema (see CLAUDE.md's Chat section).
            $table->string('image_url')->nullable();

            // Doubles as "delivered/acknowledged" — set the moment the
            // client's poll has processed this row at all (shown as a
            // banner, suppressed because the relevant screen was
            // already open, or suppressed because only a chime was
            // due), not a separate "seen vs read" distinction. There is
            // no notification-history/inbox UI in this app (out of
            // scope for this round) — once acknowledged, a row is never
            // surfaced again.
            $table->timestamp('read_at')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
    }
};
