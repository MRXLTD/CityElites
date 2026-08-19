<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A conversation can span multiple applications/visits over time (the same
 * brand and influencer collaborating on more than one campaign) — an event
 * card needs to know exactly which Visit it's about so tapping it opens the
 * right one, not just "the conversation's latest."
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->after('event_note')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visit_id');
        });
    }
};
