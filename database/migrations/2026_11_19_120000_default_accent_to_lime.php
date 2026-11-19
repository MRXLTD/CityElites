<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Rawtracks design makes lime the default accent. 'blue' was the old
 * default that almost nobody chose on purpose, so it moves to lime too.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN accent_color SET DEFAULT 'lime'");
        DB::table('users')->where('accent_color', 'blue')->update(['accent_color' => 'lime']);
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN accent_color SET DEFAULT 'blue'");
    }
};
