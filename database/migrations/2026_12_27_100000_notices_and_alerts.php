<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What members and admins hear about, by email and push; alerts about new invitations; errors collected in the admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // {kind: {email: bool, push: bool}}; what is missing is on (NoticeKind).
            $table->jsonb('notification_settings')->nullable();
            $table->timestamp('digest_sent_at')->nullable();
        });

        Schema::table('collab_reads', function (Blueprint $table) {
            // The newest message an "unread" email told them about.
            $table->unsignedBigInteger('emailed_message_id')->nullable();
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->timestamp('announced_at')->nullable()->index();
        });
        // What is already online is not news.
        DB::table('offers')->update(['announced_at' => now()]);

        // Phones that take push notifications (Apple's tokens). Gone with the sign-in they came from.
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->nullable()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('platform', 10)->default('ios');
            $table->string('token', 200)->unique();
            $table->boolean('sandbox')->default(false);
            $table->string('app_version', 30)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Which creators an invitation is news for, and when they were told.
        Schema::create('invitation_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->timestamp('told_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'offer_id']);
            $table->index(['told_at', 'created_at']);
        });

        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 40)->unique();
            $table->string('source', 10);
            $table->string('title', 500);
            $table->string('place', 300)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->string('version', 30)->nullable();
            $table->jsonb('sample')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
        Schema::dropIfExists('invitation_alerts');
        Schema::dropIfExists('devices');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('announced_at'));
        Schema::table('collab_reads', fn (Blueprint $table) => $table->dropColumn('emailed_message_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['notification_settings', 'digest_sent_at']));
    }
};
