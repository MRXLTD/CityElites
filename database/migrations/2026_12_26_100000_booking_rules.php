<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Booking rules (user decisions 2026-12-25): a booking keeps the terms it was
 * made on; content has a deadline; a forgotten scan is asked about instead of
 * becoming a no-show; ratings are one to five stars with a comment and close
 * after 14 days; a request is answered within 72 hours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            /** Days after the visit to deliver: 3, 7, 14 or 30. */
            $table->unsignedSmallInteger('deliver_days')->default(14);
            /** What the brand may do with the content: none, own (its channels), ads (also paid ads). */
            $table->string('content_reuse', 8)->default('none');
            /** A creator who has been there may ask again for another date. */
            $table->boolean('repeat_allowed')->default(false);
        });

        Schema::table('collaborations', function (Blueprint $table) {
            $table->jsonb('terms')->nullable();
            $table->jsonb('terms_proposed')->nullable();
            $table->timestamp('terms_proposed_at')->nullable();
            $table->timestamp('answer_by')->nullable();
            $table->unsignedSmallInteger('answer_reminders')->default(0);
            $table->timestamp('deliver_by')->nullable();
            $table->timestamp('deliver_reminded_at')->nullable();
            $table->timestamp('deliver_overdue_at')->nullable();
            $table->timestamp('arrival_asked_at')->nullable();
            $table->timestamp('arrival_asked_creator_at')->nullable();
            $table->timestamp('no_show_at')->nullable();
            $table->timestamp('objected_at')->nullable();
            $table->text('objection_note')->nullable();
            $table->unsignedSmallInteger('brand_stars')->nullable();
            $table->unsignedSmallInteger('creator_stars')->nullable();
            $table->text('brand_comment')->nullable();
            $table->text('creator_comment')->nullable();
            $table->timestamp('rating_closes_at')->nullable();
            $table->timestamp('ratings_closed_at')->nullable();
            $table->boolean('late_cancel')->default(false);
            $table->index(['status', 'answer_by']);
            $table->index(['status', 'deliver_by']);
        });

        // Ratings so far: yes becomes 5 stars, no becomes 2 (user decision 2026-12-25).
        DB::statement('UPDATE collaborations SET brand_stars = CASE WHEN brand_rates_creator THEN 5 ELSE 2 END WHERE brand_rates_creator IS NOT NULL');
        DB::statement('UPDATE collaborations SET creator_stars = CASE WHEN creator_rates_brand THEN 5 ELSE 2 END WHERE creator_rates_brand IS NOT NULL');
        // Bookings already under way get their terms and full time from today.
        DB::statement("UPDATE collaborations c SET terms = jsonb_build_object('title', coalesce(o.name, p.name), 'description', p.description, 'brief', o.brand_brief, 'collaboration_type', o.collaboration_type, 'rewards', o.rewards, 'guests_allowed', o.guests_allowed, 'deliver_days', o.deliver_days, 'content_reuse', o.content_reuse) FROM offers o JOIN campaigns p ON p.id = o.campaign_id WHERE o.id = c.offer_id");
        DB::statement("UPDATE collaborations SET answer_by = now() + interval '72 hours' WHERE status = 'requested' AND initiated_by <> 'brand'");
        DB::statement("UPDATE collaborations SET deliver_by = now() + interval '14 days' WHERE status = 'checked_in'");
        DB::statement("UPDATE collaborations SET rating_closes_at = now() + interval '14 days' WHERE status IN ('delivered', 'completed') AND (brand_rated_at IS NULL OR creator_rated_at IS NULL)");
        DB::statement("UPDATE collaborations SET late_cancel = true WHERE id IN (SELECT collaboration_id FROM collaboration_events WHERE type = 'cancelled' AND payload->>'late' = 'true')");
    }

    public function down(): void
    {
        Schema::table('collaborations', function (Blueprint $table) {
            $table->dropIndex(['status', 'answer_by']);
            $table->dropIndex(['status', 'deliver_by']);
            $table->dropColumn(['terms', 'terms_proposed', 'terms_proposed_at', 'answer_by', 'answer_reminders', 'deliver_by', 'deliver_reminded_at', 'deliver_overdue_at',
                'arrival_asked_at', 'arrival_asked_creator_at', 'no_show_at', 'objected_at', 'objection_note', 'brand_stars', 'creator_stars', 'brand_comment', 'creator_comment',
                'rating_closes_at', 'ratings_closed_at', 'late_cancel']);
        });
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['deliver_days', 'content_reuse', 'repeat_allowed']));
    }
};
