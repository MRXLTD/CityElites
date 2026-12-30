<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paying a plan by the year, for less (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            // What a year saves: percent, amount or months; null = only by the month.
            $table->string('year_off_kind', 10)->nullable();
            $table->unsignedInteger('year_off')->default(0);
            $table->unsignedInteger('year_off_gbp')->default(0);
            // A product of its own at Stripe, so that a discount on months never counts for a year.
            $table->string('stripe_year_product_id')->nullable();
            $table->string('stripe_year_price_id')->nullable();
            $table->unsignedInteger('stripe_year_price_cents')->nullable();
            $table->string('stripe_year_gbp_price_id')->nullable();
            $table->unsignedInteger('stripe_year_gbp_price_cents')->nullable();
        });
        Schema::table('brand_subscriptions', function (Blueprint $table) {
            $table->string('period', 5)->default('month');
            // What takes over when a paid year ends, and free months that come after it.
            $table->foreignId('next_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->unsignedSmallInteger('free_months')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('brand_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('next_plan_id');
            $table->dropColumn(['period', 'free_months']);
        });
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['year_off_kind', 'year_off', 'year_off_gbp', 'stripe_year_product_id', 'stripe_year_price_id', 'stripe_year_price_cents', 'stripe_year_gbp_price_id', 'stripe_year_gbp_price_cents']));
    }
};
