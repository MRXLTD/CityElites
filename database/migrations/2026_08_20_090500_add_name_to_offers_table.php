<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional display name for an offer — defaults to the campaign name
     * when blank (Offer::displayName()). Surfaced on the offer-centric
     * Chats list once conversations are scoped per-application.
     */
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('name')->nullable()->after('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
