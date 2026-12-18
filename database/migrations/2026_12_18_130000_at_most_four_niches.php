<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Creators and invitations have at most four niches (2026-12-18): anyone
 * with more keeps the first four they chose.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['influencer_content_niches' => 'influencer_profile_id', 'campaign_niches' => 'campaign_id'] as $table => $owner) {
            DB::statement("DELETE FROM {$table} WHERE id IN (
                SELECT id FROM (SELECT id, ROW_NUMBER() OVER (PARTITION BY {$owner} ORDER BY id) AS n FROM {$table}) ranked WHERE n > 4
            )");
        }
    }

    public function down(): void
    {
        // The trimmed niches are not restored.
    }
};
