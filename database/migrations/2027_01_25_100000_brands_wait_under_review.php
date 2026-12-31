<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Brands our team has yet to answer see "Under review", as creators do (user decision 2026-12-31); until now they looked around. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE users SET account_status = 1 FROM brand_profiles b
            WHERE b.user_id = users.id AND users.account_status = 2 AND b.approved_at IS NULL AND b.declined_at IS NULL
              AND EXISTS (SELECT 1 FROM membership_requests r WHERE r.user_id = users.id AND r.status IN ('pending', 'waitlisted'))");
    }

    public function down(): void {}
};
