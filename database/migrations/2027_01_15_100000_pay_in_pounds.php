<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Euro or British Pound, chosen with the first paid plan (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            /** Empty: this plan can't be paid in pounds. */
            $table->unsignedInteger('price_gbp_cents')->nullable();
            $table->string('stripe_gbp_price_id')->nullable();
            $table->unsignedInteger('stripe_gbp_price_cents')->nullable();
        });
        Schema::table('plan_discounts', fn (Blueprint $table) => $table->unsignedInteger('amount_gbp_cents')->nullable());
        Schema::table('brand_subscriptions', fn (Blueprint $table) => $table->string('currency', 3)->default('eur'));
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['price_gbp_cents', 'stripe_gbp_price_id', 'stripe_gbp_price_cents']));
        Schema::table('plan_discounts', fn (Blueprint $table) => $table->dropColumn('amount_gbp_cents'));
        Schema::table('brand_subscriptions', fn (Blueprint $table) => $table->dropColumn('currency'));
    }
};
