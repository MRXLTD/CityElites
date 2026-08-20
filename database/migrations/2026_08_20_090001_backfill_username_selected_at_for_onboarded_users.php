<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Grandfathers in every account that had ALREADY finished onboarding
     * before the username-choice step existed — without this, every real
     * already-onboarded brand/influencer would be retroactively redirected
     * to "choose a username" on their very next login (EnsureProfileCompleted's
     * new username_selected_at gate has no way to distinguish "never
     * chosen" from "chose one before this feature existed"). A user still
     * mid-onboarding is deliberately NOT backfilled — routing them through
     * the new step first, ahead of wherever they currently are, is the
     * intended behavior, not a regression.
     */
    public function up(): void
    {
        $now = now();

        DB::table('users')
            ->whereIn('account_type', ['influencer', 'brand'])
            ->whereNull('username_selected_at')
            ->where(function ($query) {
                $query->whereIn('id', DB::table('brand_profiles')->whereNotNull('profile_completed_at')->select('user_id'))
                    ->orWhereIn('id', DB::table('influencer_profiles')->whereNotNull('profile_completed_at')->select('user_id'));
            })
            ->update(['username_selected_at' => $now]);
    }

    public function down(): void
    {
        // Intentionally irreversible — there's no way to tell a
        // genuinely-backfilled row apart from one a user set for real
        // after this ran, and re-nulling every onboarded account's
        // username_selected_at would just recreate the exact bug this
        // migration exists to prevent.
    }
};
