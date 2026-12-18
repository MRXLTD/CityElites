<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A creator's status fixed by an admin (null = worked out from the rules),
 * with when and by whom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->string('status_override', 20)->nullable();
            $table->timestamp('status_override_at')->nullable();
            $table->foreignId('status_override_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_override_by');
            $table->dropColumn(['status_override', 'status_override_at']);
        });
    }
};
