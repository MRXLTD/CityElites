<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->cascadeOnDelete();

            // Whichever user (brand or influencer side) actually sent
            // it — not influencer_profile_id/brand_profile_id, since a
            // conversation already pins down which two parties are
            // talking; this only needs to say WHICH of them sent a
            // given message, and users.id is what auth() already gives
            // every controller action for free.
            $table->foreignId('sender_user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->text('body');

            // Powers InfluencerProfile::averageReplyTimeLabel() — the
            // gap between a brand's message and the influencer's own
            // next message afterward doesn't need a separate "read"
            // receipt column; it's derived directly from created_at
            // timestamps across a conversation's messages (see that
            // method). read_at exists purely for the chat UI's own
            // "Delivered & Read" line, unrelated to the reply-time calc.
            $table->timestamp('read_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
