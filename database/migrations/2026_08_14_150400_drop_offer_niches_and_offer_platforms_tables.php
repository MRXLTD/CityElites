<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('offer_niches');
        Schema::dropIfExists('offer_platforms');
    }

    public function down(): void
    {
        Schema::create('offer_niches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('offer_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('content_niche_id')
                ->constrained('content_niches')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['offer_id', 'content_niche_id']);
        });

        Schema::create('offer_platforms', function (Blueprint $table) {
            $table->id();

            $table->foreignId('offer_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('platform', 20);

            $table->timestamps();

            $table->unique(['offer_id', 'platform']);
        });
    }
};
