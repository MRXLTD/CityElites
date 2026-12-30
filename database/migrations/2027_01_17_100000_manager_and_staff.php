<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Managers and Staff in a brand's team (user decision 2026-12-30). Everybody who is in one keeps the access they have. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('brand_team')->update(['role' => 'manager']);
        Schema::table('brand_team', fn (Blueprint $t) => $t->string('role', 20)->default('manager')->change());
        // An open invitation was sent when everybody had the same access.
        Schema::table('team_invites', fn (Blueprint $t) => $t->string('role', 20)->default('manager'));
    }

    public function down(): void
    {
        Schema::table('team_invites', fn (Blueprint $t) => $t->dropColumn('role'));
        Schema::table('brand_team', fn (Blueprint $t) => $t->string('role', 20)->default('full')->change());
        DB::table('brand_team')->update(['role' => 'full']);
    }
};
