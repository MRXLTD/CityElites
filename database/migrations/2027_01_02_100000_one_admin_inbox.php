<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The website's messages wait in the admin's inbox until they are answered or put away (user decision 2026-12-25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->index();
        });
        // Read counted as dealt with until now.
        DB::statement('UPDATE contact_messages SET closed_at = COALESCE(replied_at, read_at)');
    }

    public function down(): void
    {
        Schema::table('contact_messages', fn (Blueprint $table) => $table->dropColumn('closed_at'));
    }
};
