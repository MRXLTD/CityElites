<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Activate your card" (2026-12-18): a creator approved from now on gets an
 * account at once and a welcome email with their card number, which signs
 * them in once (with the email it was sent to). Members who already use the
 * app have nothing to activate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('card_activated_at')->nullable();
        });
        DB::table('users')->update(['card_activated_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('card_activated_at');
        });
    }
};
