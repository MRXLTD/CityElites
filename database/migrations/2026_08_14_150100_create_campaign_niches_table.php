<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_niches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('campaign_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('content_niche_id')
                ->constrained('content_niches')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['campaign_id', 'content_niche_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_niches');
    }
};
