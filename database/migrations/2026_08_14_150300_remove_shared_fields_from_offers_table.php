<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn([
                'name',
                'description',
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

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->string('collaboration_type')->nullable();
            $table->text('brand_brief')->nullable();
            $table->string('payment_type')->nullable();
            $table->decimal('cash_amount', 8, 2)->nullable();
            $table->text('comped_description')->nullable();
            $table->unsignedInteger('min_followers')->nullable();
            $table->boolean('allow_ineligible_to_apply')->default(false);
        });
    }
};
