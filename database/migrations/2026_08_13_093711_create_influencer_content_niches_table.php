<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('influencer_content_niches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->foreignId('content_niche_id')
                ->constrained('content_niches')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique([
                'influencer_profile_id',
                'content_niche_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('influencer_content_niches');
    }
};