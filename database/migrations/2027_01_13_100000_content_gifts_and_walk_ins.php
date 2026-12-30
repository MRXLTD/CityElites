<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exactly what content is wanted and in which languages, gifts, walk-ins, an
 * address for one invitation alone; no more minimum of followers, extras for a
 * status, places for tonight or use of the content (user decisions 2026-12-30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            /** What the creator makes: [{platform: string|null, format, count}] (Collaboration\Content); null: from before 0.20, the brief says it. */
            $table->jsonb('content')->nullable();
            /** Languages of the content, by their codes; null: any. */
            $table->jsonb('languages')->nullable();
            /** Gifts: post, pickup or code. */
            $table->string('gift_by', 10)->nullable();
            /** ... whoever asks first gets it, without waiting for an answer. */
            $table->boolean('gift_first_come')->default(false);
            /** ... where to collect it, the code or the link: only for those who have it. */
            $table->text('gift_details')->nullable();
            $table->unsignedSmallInteger('deliver_days')->default(7)->change();
        });
        // Every platform was the usual choice and meant "whichever they have".
        DB::statement('DELETE FROM offer_platforms WHERE offer_id IN (SELECT offer_id FROM offer_platforms GROUP BY offer_id HAVING count(DISTINCT platform) >= 5)');
        // What a status got on top was promised to those already booked: it becomes one of their rewards.
        DB::statement("UPDATE collaborations SET terms = jsonb_set(terms::jsonb, '{rewards}', COALESCE(terms::jsonb->'rewards', '[]'::jsonb) || jsonb_build_array(jsonb_build_object('type', 'custom', 'details', terms::jsonb->'extra'->>'details')))
            WHERE COALESCE(terms::jsonb->'extra'->>'details', '') <> ''");
        // What the brand may do with the content is not part of an invitation any more either.
        foreach (['terms', 'terms_proposed'] as $column) {
            DB::statement("UPDATE collaborations SET {$column} = {$column}::jsonb - 'extra' - 'content_reuse' WHERE {$column} IS NOT NULL");
        }
        // Nothing left to agree to.
        DB::statement('UPDATE collaborations SET terms_proposed = NULL, terms_proposed_at = NULL WHERE terms_proposed IS NOT NULL AND terms_proposed::jsonb = terms::jsonb');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['content_reuse', 'min_followers', 'extra_status', 'extra_guests', 'extra_details']));

        Schema::table('offer_slots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_location_id');
            $table->dropColumn('tonight');
            /** Made at the door for one creator; it is in no list of dates. */
            $table->boolean('walk_in')->default(false);
            /** Any time between these, on the clock of the place ("10:00"); null: the whole day. */
            $table->string('any_from', 5)->nullable();
            $table->string('any_until', 5)->nullable();
        });

        Schema::table('collaborations', function (Blueprint $table) {
            /** Since when the other side has been asked (again, after the waitlist). */
            $table->timestamp('asked_at')->nullable();
            $table->boolean('walk_in')->default(false);
            /** A gift: nobody visits, nothing is handed in. */
            $table->boolean('is_gift')->default(false)->index();
            /** Encrypted; this brand alone sees it, and it goes 30 days after the gift arrived. */
            $table->text('gift_address')->nullable();
            $table->timestamp('gift_address_at')->nullable();
            $table->timestamp('gift_sent_at')->nullable();
            $table->string('gift_note', 300)->nullable();
            $table->unsignedSmallInteger('gift_reminders')->default(0);
        });
        DB::statement('UPDATE collaborations SET asked_at = created_at');
        // Undecided ones get the new time to answer, on both sides.
        DB::statement("UPDATE collaborations c SET answer_by = LEAST(GREATEST(c.created_at + interval '7 days', now() + interval '1 day'), s.starts_at), answer_reminders = 0
            FROM offer_slots s WHERE s.id = c.offer_slot_id AND c.status = 'requested'");
        // Rating opens with the completion now.
        DB::statement("UPDATE collaborations SET rating_closes_at = NULL WHERE status = 'delivered'");

        Schema::table('brand_locations', function (Blueprint $table) {
            /** An address typed for one invitation: not one of the brand's locations. */
            $table->boolean('one_off')->default(false);
            /** Opening hours of its own; null: the brand's. */
            $table->jsonb('hours')->nullable();
        });

        // Which creators have opened an invitation; the brand sees only how many.
        Schema::create('offer_views', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['offer_id', 'user_id']);
        });

        DB::statement("UPDATE plans SET features = features - 'tonight' WHERE features IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_views');
        Schema::table('brand_locations', fn (Blueprint $table) => $table->dropColumn(['one_off', 'hours']));
        Schema::table('collaborations', fn (Blueprint $table) => $table->dropColumn(['asked_at', 'walk_in', 'is_gift', 'gift_address', 'gift_address_at', 'gift_sent_at', 'gift_note', 'gift_reminders']));
        Schema::table('offer_slots', function (Blueprint $table) {
            $table->dropColumn(['walk_in', 'any_from', 'any_until']);
            $table->boolean('tonight')->default(false);
            $table->foreignId('brand_location_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['content', 'languages', 'gift_by', 'gift_first_come', 'gift_details']);
            $table->string('content_reuse', 10)->default('none');
            $table->integer('min_followers')->nullable();
            $table->string('extra_status', 20)->nullable();
            $table->unsignedSmallInteger('extra_guests')->default(0);
            $table->string('extra_details', 300)->nullable();
        });
    }
};
