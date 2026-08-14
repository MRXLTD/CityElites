<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->dropColumn('surname');
        });
    }

    public function down(): void
    {
        Schema::table('influencer_profiles', function (Blueprint $table) {
            $table->string('surname')->after('user_id');
        });
    }
};
