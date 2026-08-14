<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedBigInteger('population')->nullable()->after('longitude');

            $table->dropIndex(['provider', 'external_id']);
            $table->unique(['provider', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique(['provider', 'external_id']);
            $table->index(['provider', 'external_id']);

            $table->dropColumn('population');
        });
    }
};
