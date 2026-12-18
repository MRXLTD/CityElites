<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A request's conversation opens when the brand starts it (or when the request
 * is accepted); before that nobody writes (user decision 2026-12-18, replaces
 * the one-message-each rule).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collaborations', function (Blueprint $table) {
            $table->timestamp('conversation_opened_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collaborations', function (Blueprint $table) {
            $table->dropColumn('conversation_opened_at');
        });
    }
};
