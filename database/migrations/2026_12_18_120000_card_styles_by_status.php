<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Card finishes by status (2026-12-18): Lime is Standard, Noir is Black,
 * Champagne is Gold, Chrome is Platinum; Pearl and Midnight are gone
 * (back to Standard). Members start on Standard and Matte. Card numbers
 * follow the new pattern with a check digit, so existing ones are reissued.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['lime' => 'standard', 'noir' => 'black', 'champagne' => 'gold', 'chrome' => 'platinum', 'pearl' => 'standard', 'midnight' => 'standard'] as $from => $to) {
            DB::table('users')->where('card_finish', $from)->update(['card_finish' => $to]);
        }
        DB::statement("ALTER TABLE users ALTER COLUMN card_finish SET DEFAULT 'standard'");
        DB::statement("ALTER TABLE users ALTER COLUMN card_shimmer SET DEFAULT 'matte'");

        $taken = [];
        $ids = DB::table('users')->whereNotNull('card_number')->orderBy('id')->pluck('id');
        DB::table('users')->whereIn('id', $ids)->update(['card_number' => null]); // the unique index
        $ids->each(function ($id) use (&$taken) {
            do {
                $n = User::newCardNumber();
            } while (isset($taken[$n]));
            $taken[$n] = true;
            DB::table('users')->where('id', $id)->update(['card_number' => $n]);
        });
    }

    public function down(): void
    {
        foreach (['standard' => 'lime', 'black' => 'noir', 'gold' => 'champagne', 'platinum' => 'chrome'] as $from => $to) {
            DB::table('users')->where('card_finish', $from)->update(['card_finish' => $to]);
        }
        DB::statement("ALTER TABLE users ALTER COLUMN card_finish SET DEFAULT 'lime'");
        DB::statement("ALTER TABLE users ALTER COLUMN card_shimmer SET DEFAULT 'sheen'");
    }
};
