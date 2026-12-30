<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Brands without a place of their own say where they work: cities, each with a radius (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_locations', function (Blueprint $table) {
            $table->boolean('remote')->default(false);
            $table->unsignedSmallInteger('radius_km')->nullable();
        });
        Schema::table('collaborations', fn (Blueprint $table) => $table->timestamp('start_confirmed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('collaborations', fn (Blueprint $table) => $table->dropColumn('start_confirmed_at'));
        Schema::table('brand_locations', fn (Blueprint $table) => $table->dropColumn(['remote', 'radius_km']));
    }
};
