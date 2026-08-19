<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Superseded by visits.brand_rated_influencer/influencer_rated_brand — the
 * old one-way "Recommend" now lives on the Visit it's actually gated by
 * (visit completion), and is bidirectional. No production data exists yet
 * to migrate (explicit permission granted to reshape/randomize all demo
 * data), so this is a plain drop rather than a data-preserving migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['recommended', 'recommended_at']);
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('recommended')->nullable();
            $table->timestamp('recommended_at')->nullable();
        });
    }
};
