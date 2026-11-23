<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What a creator receives is a list of rewards, one or more of
 * experience | product | gift_card | custom, each with the brand's own words:
 * offers.rewards = [{"type": "experience", "details": "..."}, ...] in order.
 * Replaces payment_type + comped_description/custom_terms, which are copied
 * over and no longer read (payment_type keeps the first type for reference).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->jsonb('rewards')->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE offers SET rewards = jsonb_build_array(jsonb_build_object(
                'type', CASE WHEN payment_type = 'custom' THEN 'custom' ELSE 'experience' END,
                'details', COALESCE(NULLIF(TRIM(CASE WHEN payment_type = 'custom' THEN custom_terms ELSE comped_description END), ''), 'To be agreed with the brand.')
            ))
        SQL);
        DB::statement("UPDATE offers SET payment_type = CASE WHEN payment_type = 'custom' THEN 'custom' ELSE 'experience' END");
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('rewards');
        });
    }
};
