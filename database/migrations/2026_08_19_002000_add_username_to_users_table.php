<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Backs the new /{username} and /chats/{username} URL scheme — a
 * single shared username namespace across both account types (a brand
 * and an influencer can't claim the same handle), auto-generated for
 * every existing user here and for every future one in
 * CreateNewUser::create() (see User::generateUsernameFrom()). There's
 * no username-editing UI yet — deliberately deferred, per explicit
 * instruction, to a future "profile editing" round; this migration only
 * guarantees every user HAS one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
        });

        // Backfill every existing user — self-contained (no model
        // reference) since migrations should stay correct regardless of
        // how the User model evolves later.
        DB::table('users')->orderBy('id')->select(['id', 'name'])->chunkById(100, function ($users) {
            foreach ($users as $user) {
                $base = Str::slug($user->name) ?: 'user';
                $username = $base;
                $suffix = 2;

                while (DB::table('users')->where('username', $username)->exists()) {
                    $username = $base.'-'.$suffix;
                    $suffix++;
                }

                DB::table('users')->where('id', $user->id)->update(['username' => $username]);
            }
        });

        DB::statement('ALTER TABLE users ALTER COLUMN username SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }
};
