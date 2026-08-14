<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('collaboration_type')->nullable()->after('description');
            $table->text('brand_brief')->nullable()->after('collaboration_type');
            $table->string('payment_type')->nullable()->after('brand_brief');
            $table->decimal('cash_amount', 8, 2)->nullable()->after('payment_type');
            $table->text('comped_description')->nullable()->after('cash_amount');
            $table->unsignedInteger('min_followers')->nullable()->after('total_slots');
            $table->boolean('allow_ineligible_to_apply')->default(false)->after('min_followers');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn([
                'collaboration_type',
                'brand_brief',
                'payment_type',
                'cash_amount',
                'comped_description',
                'min_followers',
                'allow_ineligible_to_apply',
            ]);
        });
    }
};
