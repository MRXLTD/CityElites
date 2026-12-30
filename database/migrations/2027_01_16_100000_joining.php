<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Somebody we could not take may ask again from a date, and is told once when it has come; brands say their city when they register (user decisions 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $t) {
            $t->timestamp('ask_again_at')->nullable();
            $t->timestamp('welcomed_again_at')->nullable();
        });
        DB::table('membership_requests')->where('status', 'declined')->whereNotNull('reviewed_at')->update(['ask_again_at' => DB::raw("reviewed_at + interval '3 months'")]);
        Schema::table('brand_profiles', fn (Blueprint $t) => $t->foreignId('city_id')->nullable()->constrained('locations')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('brand_profiles', fn (Blueprint $t) => $t->dropConstrainedForeignId('city_id'));
        Schema::table('membership_requests', fn (Blueprint $t) => $t->dropColumn(['ask_again_at', 'welcomed_again_at']));
    }
};
