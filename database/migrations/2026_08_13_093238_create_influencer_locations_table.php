<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('influencer_locations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->foreignId('location_id')
                ->constrained('locations')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('sort_order');

            $table->timestamps();

            $table->unique([
                'influencer_profile_id',
                'location_id',
            ]);

            $table->unique([
                'influencer_profile_id',
                'sort_order',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('influencer_locations');
    }
};