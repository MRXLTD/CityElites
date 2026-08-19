<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deliberately a SEPARATE table from email_verification_otps rather than
 * reusing it for a second purpose — that table/EmailVerificationService
 * back the hard, non-dismissable account-verification gate
 * (EnsureEmailVerified), and mixing "confirm a NEW address" OTPs into the
 * same rows risked a confirmed-but-unrelated code being mistaken for the
 * account gate's own (or vice versa). Same shape as that table anyway, so
 * EmailChangeService's own query logic is a close mirror of
 * EmailVerificationService's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_change_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_otps');
    }
};
