<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removed per explicit user decision: a separate application deadline
 * only confused the model — an offer's own visit window is already the
 * implicit cutoff (an influencer can't meaningfully apply to a date that
 * already needs the visit to have happened by). ApplicationController::
 * show() now filters solely on visit_window_end, same as it already did
 * alongside this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('application_deadline');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->date('application_deadline')->nullable();
        });
    }
};
