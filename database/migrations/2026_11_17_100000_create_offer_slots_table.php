<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->unsignedSmallInteger('party_size_max')->default(1);
            // Instant Book: confirmed immediately when the creator's tier allows it.
            $table->boolean('instant_book')->default(false);
            $table->string('instant_min_tier', 20)->nullable();
            $table->boolean('is_blackout')->default(false);
            $table->timestamps();

            $table->index(['offer_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_slots');
    }
};
