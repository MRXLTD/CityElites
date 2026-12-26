<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The brands a creator wants to find again (user decision 2026-12-26). */
    public function up(): void
    {
        Schema::create('saved_brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('influencer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['influencer_profile_id', 'brand_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_brands');
    }
};
