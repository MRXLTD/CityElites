<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            // 'influencer'|'brand' — an application row is now created
            // from either direction: an influencer applying to a
            // campaign themselves (the only path that existed before
            // this round), or a brand proactively inviting a specific
            // influencer to a specific offer from that influencer's own
            // profile page. Same table/status lifecycle either way —
            // this is purely a provenance marker, not a different
            // workflow, so it doesn't need its own table.
            $table->string('initiated_by', 20)->default('influencer')->after('status');

            // Whether the brand recommended this influencer after the
            // application's offer was completed — null until the brand
            // actually makes that call (the recommend prompt only shows
            // once display_status is derived as "completed", see
            // BrandApplicationController), true/false once they do.
            // Feeds InfluencerProfile::collaborationScorePercent().
            $table->boolean('recommended')->nullable()->after('initiated_by');
            $table->timestamp('recommended_at')->nullable()->after('recommended');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['initiated_by', 'recommended', 'recommended_at']);
        });
    }
};
