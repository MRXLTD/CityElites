<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Numbers typed before we counted followers ourselves: whatever was never verified is 0 until it is (user decision 2026-12-26). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('influencer_social_accounts')->whereNull('verified_at')->where('following_count', '>', 0)->update(['following_count' => 0]);
    }

    public function down(): void
    {
        // The typed numbers were never true: nothing to bring back.
    }
};
