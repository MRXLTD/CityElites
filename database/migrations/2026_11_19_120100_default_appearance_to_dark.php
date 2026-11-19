<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rawtracks is a black design: Dark becomes the default appearance. 'auto'
 * was the old default nobody chose on purpose, so it moves to dark too;
 * Light and Auto stay available in App Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN theme_mode SET DEFAULT 'dark'");
        DB::table('users')->where('theme_mode', 'auto')->update(['theme_mode' => 'dark']);
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN theme_mode SET DEFAULT 'auto'");
    }
};
