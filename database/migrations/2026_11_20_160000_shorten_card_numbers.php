<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Card numbers become 8 digits (two blocks of four): every card gets a new one. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('card_number')->update(['card_number' => null]);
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
        // Numbers stay 8 digits; the column still fits 12.
    }
};
