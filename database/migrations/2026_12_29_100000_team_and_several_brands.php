<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several people for one brand, and several brands for one login (user decision
 * 2026-12-25). A brand stays what it was, a row in `users` with its profile:
 * who works for it stands in `brand_team`. A login that isn't a brand itself
 * has the type `team`; a brand opened by somebody who already logs in has no
 * email of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ALTER COLUMN email DROP NOT NULL, ALTER COLUMN username DROP NOT NULL');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_email_unless_brand CHECK (email IS NOT NULL OR account_type = 'brand'), ADD CONSTRAINT users_username_unless_team CHECK (username IS NOT NULL OR account_type = 'team')");
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_brand_id')->nullable()->constrained('brand_profiles')->nullOnDelete();
        });

        Schema::create('brand_team', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            /** Who opened the brand: nobody takes them out. */
            $table->boolean('main')->default(false);
            /** One level for everybody for now; others can follow. */
            $table->string('role', 20)->default('full');
            $table->boolean('all_locations')->default(true);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['brand_profile_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('brand_team_locations', function (Blueprint $table) {
            $table->foreignId('team_member_id')->constrained('brand_team')->cascadeOnDelete();
            $table->foreignId('brand_location_id')->constrained()->cascadeOnDelete();
            $table->primary(['team_member_id', 'brand_location_id']);
        });
        Schema::create('team_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->boolean('all_locations')->default(true);
            $table->jsonb('location_ids')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['brand_profile_id', 'email']);
        });

        // Whom a brand's update is for, when one person works for two of them.
        Schema::table('app_notifications', function (Blueprint $table) {
            $table->foreignId('brand_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['user_id', 'brand_profile_id']);
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreignId('brand_profile_id')->nullable()->constrained()->nullOnDelete();
        });
        // Who of the team wrote and did it. The other side only ever sees the brand.
        Schema::table('collab_messages', function (Blueprint $table) {
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('collaboration_events', function (Blueprint $table) {
            $table->string('person_name', 120)->nullable();
        });

        DB::statement('INSERT INTO brand_team (brand_profile_id, user_id, main, created_at, updated_at) SELECT id, user_id, true, created_at, now() FROM brand_profiles');
        DB::statement('UPDATE app_notifications n SET brand_profile_id = b.id FROM brand_profiles b WHERE b.user_id = n.user_id');
        DB::statement('UPDATE support_tickets t SET brand_profile_id = b.id FROM brand_profiles b WHERE b.user_id = t.user_id');
    }

    public function down(): void
    {
        Schema::table('collaboration_events', fn (Blueprint $table) => $table->dropColumn('person_name'));
        Schema::table('collab_messages', fn (Blueprint $table) => $table->dropConstrainedForeignId('author_user_id'));
        Schema::table('support_tickets', fn (Blueprint $table) => $table->dropConstrainedForeignId('brand_profile_id'));
        Schema::table('app_notifications', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'brand_profile_id']);
            $table->dropConstrainedForeignId('brand_profile_id');
        });
        Schema::dropIfExists('team_invites');
        Schema::dropIfExists('brand_team_locations');
        Schema::dropIfExists('brand_team');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('current_brand_id'));
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_email_unless_brand, DROP CONSTRAINT users_username_unless_team');
    }
};
