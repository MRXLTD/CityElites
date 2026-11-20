<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A slot without a time of day: starts_at holds 23:59 of its date, the flag tells clients to say "Any time".
        Schema::table('offer_slots', function (Blueprint $table) {
            $table->boolean('any_time')->default(false)->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('offer_slots', fn (Blueprint $table) => $table->dropColumn('any_time'));
    }
};
