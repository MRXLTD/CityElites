<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set by AccountSettingsController::requestEmailChange() while
            // an email change is awaiting OTP confirmation at the NEW
            // address — `email` itself is never touched until that OTP is
            // actually verified (see EmailChangeService::confirmChange()),
            // so a user who abandons/cancels the change keeps signing in
            // with their current address the whole time.
            $table->string('pending_email')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pending_email');
        });
    }
};
