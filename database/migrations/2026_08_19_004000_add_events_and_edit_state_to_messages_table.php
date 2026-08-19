<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two additions to the messages table:
 *
 * - event_type/event_title/event_subtitle — system "card" messages that
 *   divide the conversation by offer (offer sent/accepted/declined/
 *   cancelled). A card is just a Message row with these three set and
 *   body/attachment_type left null; event_title/event_subtitle are
 *   rendered text, fully denormalized at write time (not re-derived from
 *   the Application at render time) specifically because
 *   ApplicationController::cancel() hard-deletes the Application row —
 *   the card must stay readable in the conversation forever after that.
 *
 * - edited_at — set when a text message is edited. Deletion ("unsend")
 *   uses Laravel's own SoftDeletes (added below) rather than a bespoke
 *   "unsent_at" flag: it gets every other piece of this for free — the
 *   normal messages() query, latestMessage(), hasUnreadFor(), and the
 *   reply-time stat's own query all already exclude soft-deleted rows
 *   automatically, so an unsent message really does just disappear
 *   (matching "Unsend deletes the message", not a tombstone bubble)
 *   without needing a single Blade/query change beyond this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('event_type')->nullable()->after('attachment_lng');
            $table->string('event_title')->nullable()->after('event_type');
            $table->string('event_subtitle')->nullable()->after('event_title');
            $table->timestamp('edited_at')->nullable()->after('event_subtitle');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn([
                'event_type',
                'event_title',
                'event_subtitle',
                'edited_at',
                'deleted_at',
            ]);
        });
    }
};
