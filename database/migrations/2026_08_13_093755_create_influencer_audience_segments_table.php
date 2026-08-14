<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('influencer_audience_segments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->foreignId('audience_segment_id')
                ->constrained('audience_segments')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique([
                'influencer_profile_id',
                'audience_segment_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('influencer_audience_segments');
    }
};