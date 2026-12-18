<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leaving (user decision 2026-12-18). Pause: `users.paused_at` (signing in
 * again clears it; after a year paused the card is cancelled, with a warning
 * email a week before, `pause_warned_at`). Cancel my card: the account is
 * removed, and `cancelled_cards` keeps who held which card so a later
 * application can be reviewed; card numbers are never given out again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('pause_warned_at')->nullable();
        });

        Schema::create('cancelled_cards', function (Blueprint $table) {
            $table->id();
            $table->string('card_number', 16)->nullable()->unique();
            $table->string('code', 8)->nullable();
            $table->string('account_type', 20);
            $table->string('name', 255);
            $table->string('email', 255)->index();
            $table->string('username', 255)->nullable();
            $table->string('status', 20)->nullable();
            $table->string('how', 20); // member | inactive | admin
            $table->text('reason')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('cancelled_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cancelled_cards');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['paused_at', 'pause_warned_at']);
        });
    }
};
