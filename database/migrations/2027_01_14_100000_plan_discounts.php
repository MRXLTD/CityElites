<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Discounts on plans, set by an admin and given at Stripe too (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_discounts', function (Blueprint $table) {
            $table->id();
            /** Begins the name of its coupons at Stripe. */
            $table->string('code', 24)->unique();
            $table->string('name', 40);
            /** One of the two. */
            $table->unsignedSmallInteger('percent')->nullable();
            $table->unsignedInteger('amount_cents')->nullable();
            /** How many payments it is for; empty = every one. */
            $table->unsignedSmallInteger('months')->nullable();
            $table->boolean('for_new')->default(false);
            $table->boolean('for_first')->default(false);
            $table->boolean('for_existing')->default(false);
            $table->jsonb('plan_ids');
            $table->timestamp('starts_at');
            /** Until when it can be taken; whoever has it keeps it. */
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Every brand has each discount once.
        Schema::create('plan_discount_uses', function (Blueprint $table) {
            $table->foreignId('discount_id')->constrained('plan_discounts')->cascadeOnDelete();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['discount_id', 'brand_profile_id']);
        });

        Schema::table('brand_subscriptions', function (Blueprint $table) {
            $table->foreignId('discount_id')->nullable()->constrained('plan_discounts')->nullOnDelete();
            /** What is paid with it; `price_cents` stays the plan's own price. */
            $table->unsignedInteger('sale_cents')->nullable();
            /** The first payment in full again; empty = never. */
            $table->timestamp('sale_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('brand_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_id');
            $table->dropColumn(['sale_cents', 'sale_until']);
        });
        Schema::dropIfExists('plan_discount_uses');
        Schema::dropIfExists('plan_discounts');
    }
};
