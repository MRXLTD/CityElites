<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            // 'all' | 'specific' — same explicit-mode convention as
            // timing_mode (offer-timing-fields.blade.php)/capacity_mode.
            // Default 'all' rather than nullable: every offer created
            // before multi-location existed was implicitly available at
            // the brand's one and only location, which 'all' reproduces
            // exactly (and keeps working automatically if that brand adds
            // more locations later) — no backfill data migration needed,
            // the default itself IS the correct backfilled value.
            $table->string('location_mode', 20)->default('all')->after('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('location_mode');
        });
    }
};
