<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_profile_id')
                ->constrained('brand_profiles')
                ->cascadeOnDelete();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->timestamps();

            // One conversation per brand+influencer pair, shared across
            // however many campaigns/applications exist between them —
            // not scoped to a single application, since the same two
            // parties reasonably keep talking across multiple
            // campaigns over time.
            $table->unique(['brand_profile_id', 'influencer_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
