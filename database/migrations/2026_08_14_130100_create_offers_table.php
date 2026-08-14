<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('campaign_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('name');
            $table->text('description')->nullable();

            $table->string('collaboration_type');
            $table->text('brand_brief')->nullable();

            $table->string('payment_type');
            $table->decimal('cash_amount', 8, 2)->nullable();
            $table->text('comped_description')->nullable();

            $table->unsignedInteger('slots')->nullable();

            $table->unsignedInteger('min_followers')->nullable();
            $table->boolean('allow_ineligible_to_apply')->default(false);

            $table->date('application_deadline')->nullable();
            $table->date('visit_window_start')->nullable();
            $table->date('visit_window_end')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
