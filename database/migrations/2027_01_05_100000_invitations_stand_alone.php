<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every invitation stands alone: what its collection held (brand, status,
 * description, niches, and its name and cover where the invitation had none)
 * moves onto it, and collections go. With them go the tables and columns of the
 * retired first app, the check-in PIN, the old join links, the brands' statuses
 * and the members' bios (user decisions 2026-12-25).
 */
return new class extends Migration
{
    private const TABLES = ['messages', 'conversations', 'visits', 'applications', 'campaign_niches', 'campaigns', 'brand_levels', 'email_verification_otps', 'influencer_audience_segments', 'audience_segments'];

    public function up(): void
    {
        // The first app's records: there are none left, and this stops rather than lose any.
        foreach (['applications', 'visits', 'conversations', 'messages'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The table {$table} still holds records of the first app.");
            }
        }

        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('brand_profile_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active')->after('brand_profile_id');
            $table->text('description')->nullable();
        });
        DB::statement("UPDATE offers o SET brand_profile_id = c.brand_profile_id, status = c.status, description = coalesce(c.description, ''),
            name = coalesce(nullif(o.name, ''), c.name), feature_image = coalesce(nullif(o.feature_image, ''), c.feature_image)
            FROM campaigns c WHERE c.id = o.campaign_id");
        DB::statement('ALTER TABLE offers ALTER COLUMN brand_profile_id SET NOT NULL');
        Schema::table('offers', fn (Blueprint $table) => $table->index(['brand_profile_id', 'status']));

        Schema::create('offer_niches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_niche_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['offer_id', 'content_niche_id']);
        });
        DB::statement('INSERT INTO offer_niches (offer_id, content_niche_id, created_at, updated_at)
            SELECT DISTINCT o.id, n.content_niche_id, now()::timestamp(0), now()::timestamp(0) FROM offers o JOIN campaign_niches n ON n.campaign_id = o.campaign_id');

        foreach ([
            'offers' => ['campaign_id', 'payment_type', 'cash_amount', 'cash_description', 'comped_description', 'custom_terms'],
            'collaborations' => ['pass_token', 'pass_pin', 'pass_expires_at'],
            'membership_requests' => ['invite_token_hash', 'invite_expires_at'],
            'influencer_profiles' => ['bio'],
            'brand_profiles' => ['bio', 'status_override', 'status_override_at', 'status_override_by'],
        ] as $table => $columns) {
            foreach (array_filter($columns, fn (string $c) => Schema::hasColumn($table, $c)) as $column) {
                // With the column go its index and its foreign key.
                DB::statement("ALTER TABLE {$table} DROP COLUMN {$column} CASCADE");
            }
        }
        foreach (self::TABLES as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table} CASCADE");
        }
    }

    /** Not to be undone: the way back is the backup made before it. */
    public function down(): void
    {
        throw new RuntimeException('This cannot be undone. Restore the backup made before it.');
    }
};
