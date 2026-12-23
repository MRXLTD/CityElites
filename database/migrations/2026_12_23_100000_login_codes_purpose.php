<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** login_codes also holds password reset codes (App\Domain\Identity\ResetCodes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_codes', fn (Blueprint $table) => $table->string('purpose', 10)->default('login'));
    }

    public function down(): void
    {
        Schema::table('login_codes', fn (Blueprint $table) => $table->dropColumn('purpose'));
    }
};
