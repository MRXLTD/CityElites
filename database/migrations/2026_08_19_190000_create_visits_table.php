<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('proposed');

            $table->date('proposed_date')->nullable();
            $table->foreignId('proposed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('proposed_at')->nullable();

            $table->date('scheduled_date')->nullable();
            $table->timestamp('scheduled_at')->nullable();

            $table->string('qr_token', 64)->nullable();
            $table->string('pin_code', 4)->nullable();
            $table->timestamp('code_expires_at')->nullable();

            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->boolean('brand_rated_influencer')->nullable();
            $table->timestamp('brand_rated_influencer_at')->nullable();
            $table->boolean('influencer_rated_brand')->nullable();
            $table->timestamp('influencer_rated_brand_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
