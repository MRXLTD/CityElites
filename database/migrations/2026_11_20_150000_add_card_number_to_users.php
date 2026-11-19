<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Member cards show a real card number: 12 random digits (never sequential,
 * so nothing about the membership can be read from it). Every creator gets
 * one now; new creators get one with their first card (User::cardNumber()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('card_number', 12)->nullable()->unique();
        });

        $used = [];
        foreach (DB::table('users')->where('account_type', 'influencer')->orderBy('id')->pluck('id') as $id) {
            do {
                $n = User::newCardNumber();
            } while (isset($used[$n]));
            $used[$n] = true;
            DB::table('users')->where('id', $id)->update(['card_number' => $n]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['card_number']);
            $t->dropColumn('card_number');
        });
    }
};
