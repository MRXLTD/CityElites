<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Discover moved from /explore to /discover: rewrite stored notification links. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_notifications')) {
            DB::statement("UPDATE app_notifications SET url = regexp_replace(url, '^/explore(?=/|$)', '/discover') WHERE url ~ '^/explore(/|$)'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_notifications')) {
            DB::statement("UPDATE app_notifications SET url = regexp_replace(url, '^/discover(?=/|$)', '/explore') WHERE url ~ '^/discover(/|$)'");
        }
    }
};
