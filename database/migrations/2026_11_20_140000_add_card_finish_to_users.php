<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The member card's finish and shimmer (App Settings → Member card). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('card_finish', 20)->default('lime');
            $t->string('card_shimmer', 20)->default('sheen');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['card_finish', 'card_shimmer']);
        });
    }
};
