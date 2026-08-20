<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advertisement-type collaborations need brand approval before the
 * influencer's content counts as done — a 'review'-type offer's visit
 * flow is completely unchanged (straight from completed to rating, as
 * before this migration). Only relevant when the visit's application's
 * offer is collaboration_type === 'advertisement' (see Offer.
 * collaboration_type) — nothing here is enforced at the DB level for
 * that, the app layer (VisitController::submitContent()) is what
 * actually gates it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('content_status', 20)->nullable()->after('completed_by_user_id');
            $table->string('content_url')->nullable()->after('content_status');
            $table->text('content_note')->nullable()->after('content_url');
            $table->timestamp('content_submitted_at')->nullable()->after('content_note');
            $table->timestamp('content_reviewed_at')->nullable()->after('content_submitted_at');
            $table->foreignId('content_reviewed_by_user_id')->nullable()->after('content_reviewed_at')->constrained('users')->nullOnDelete();
            $table->text('content_review_note')->nullable()->after('content_reviewed_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_reviewed_by_user_id');
            $table->dropColumn(['content_status', 'content_url', 'content_note', 'content_submitted_at', 'content_reviewed_at', 'content_review_note']);
        });
    }
};
