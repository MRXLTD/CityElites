<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Distinguishes "hasn't chosen a real username yet" from "hasn't
     * finished the rest of onboarding yet" — profile_completed_at alone
     * can't do this, since it stays null through the entire wizard
     * including the new username step this column gates.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('username_selected_at')->nullable()->after('username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username_selected_at');
        });
    }
};
