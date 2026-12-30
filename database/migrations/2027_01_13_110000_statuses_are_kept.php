<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The highest status a creator has earned: once reached it stays (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', fn (Blueprint $t) => $t->smallInteger('status_reached')->default(0));
        // One an admin set by hand was not earned.
        DB::table('influencer_profiles')->whereNull('status_override')->update(['status_reached' => DB::raw('status_rank')]);
    }

    public function down(): void
    {
        Schema::table('influencer_profiles', fn (Blueprint $t) => $t->dropColumn('status_reached'));
    }
};
