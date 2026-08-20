<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conversations move from "one per brand+influencer pair, shared
     * across every campaign" to "one per Application, created only on
     * accept or an explicit Chat decision" — a fundamentally different
     * shape, not a backward-compatible extension. All chat data in this
     * environment is disposable demo/test data (see CLAUDE.md), so old
     * rows are wiped rather than migrated forward.
     */
    public function up(): void
    {
        DB::table('messages')->delete();
        DB::table('conversations')->delete();

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['brand_profile_id', 'influencer_profile_id']);

            // Nullable PERMANENTLY, not just transiently for this
            // migration — ApplicationController::cancel() hard-deletes
            // the Application row while the Conversation and its
            // event-log Messages must survive
            // (Conversation::latestEventType()'s docblock already
            // establishes this requirement for the old model; it applies
            // identically here). nullOnDelete() is what makes that
            // possible. Every conversation-creation path always supplies
            // an application_id at creation time — only the FK's delete
            // behavior can null it out afterward.
            $table->foreignId('application_id')
                ->nullable()
                ->after('influencer_profile_id')
                ->constrained('applications')
                ->nullOnDelete();

            // Postgres treats each NULL as distinct under a unique index,
            // so this coexists fine with the nullable column above — an
            // application_id is unique only among conversations that
            // still have a live one.
            $table->unique('application_id');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['application_id']);
            $table->dropConstrainedForeignId('application_id');
            $table->unique(['brand_profile_id', 'influencer_profile_id']);
        });
    }
};
