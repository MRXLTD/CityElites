<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What brands pay for (user decision 2026-12-25): plans an admin can change,
 * free time a brand is given, its subscription at Stripe and the invoices from
 * there. No plan leaves anything out at the start.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Small rules an admin changes on a page of their own, not in `.env`.
        Schema::create('options', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->jsonb('value');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name', 40);
            $table->string('tagline', 160)->nullable();
            /** A month, without VAT, in cents of a euro. */
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            /** feature => {on, limit}; one that isn't named is included without a limit. */
            $table->jsonb('features')->nullable();
            /** Whether brands can choose it; one that is taken back stays with those who have it. */
            $table->boolean('offered')->default(true);
            $table->string('stripe_product_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->unsignedInteger('stripe_price_cents')->nullable();
            $table->timestamps();
        });

        // Free time: the first months, a business they brought in, a present from the team, a paid month they keep.
        Schema::create('plan_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('reason', 20);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('note', 200)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('from_brand_id')->nullable()->constrained('brand_profiles')->nullOnDelete();
            /** They know that it ends soon, and that it has ended. */
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
            $table->index(['brand_profile_id', 'ends_at']);
        });

        Schema::create('brand_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete();
            /** Made with a live key; those of a test account go when the live one is connected. */
            $table->boolean('live')->default(false);
            $table->string('stripe_customer_id')->unique();
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->string('stripe_item_id')->nullable();
            /** The Checkout page that is open, if one is. */
            $table->string('checkout_id')->nullable();
            /** Stripe's word: trialing, active, past_due, unpaid, canceled … Empty before the first one. */
            $table->string('status', 30)->nullable();
            $table->unsignedInteger('price_cents')->nullable();
            $table->timestamp('renews_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('past_due_since')->nullable();
            $table->string('card_brand', 30)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('brand_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_invoice_id')->unique();
            $table->string('number', 60)->nullable();
            $table->string('status', 30);
            $table->unsignedInteger('total_cents');
            $table->string('currency', 3);
            $table->string('page_url', 600)->nullable();
            $table->string('pdf_url', 600)->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
        });

        // Stripe may send the same event twice.
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type', 80);
            $table->timestamp('created_at');
        });

        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->foreignId('referred_by_id')->nullable()->constrained('brand_profiles')->nullOnDelete();
            $table->timestamp('referral_rewarded_at')->nullable();
        });

        $now = now();
        foreach ([
            ['free', 'Free', 'Everything you need to host your first creators.', 0],
            ['plus', 'Plus', 'For a place that hosts creators every month.', 6900],
            ['pro', 'Pro', 'For brands with several places and a team.', 9900],
        ] as $i => [$slug, $name, $tagline, $price]) {
            DB::table('plans')->insert(['slug' => $slug, 'name' => $name, 'tagline' => $tagline, 'price_cents' => $price, 'position' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        // The brands that are here already get the same free months as new ones, from today.
        DB::statement("INSERT INTO plan_grants (brand_profile_id, plan_id, reason, starts_at, ends_at, created_at, updated_at)
            SELECT b.id, p.id, 'welcome', now(), now() + interval '3 months', now(), now() FROM brand_profiles b CROSS JOIN plans p WHERE p.slug = 'pro' AND b.approved_at IS NOT NULL");
    }

    public function down(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_id');
            $table->dropColumn('referral_rewarded_at');
        });
        foreach (['stripe_events', 'brand_invoices', 'brand_subscriptions', 'plan_grants', 'plans', 'options'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
