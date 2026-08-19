<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Independent of account_status (registration/verification
            // progress) — a suspended account can be fully verified and
            // still blocked from logging in entirely, by an admin's
            // decision rather than the user's own progress through the
            // app. Nullable: null = not suspended, timestamp = when an
            // admin suspended it.
            $table->timestamp('suspended_at')->nullable()->after('account_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('suspended_at');
        });
    }
};
