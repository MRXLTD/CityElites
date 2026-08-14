<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_platforms', function (Blueprint $table) {
            $table->id();

            $table->foreignId('campaign_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('platform', 20);

            $table->timestamps();

            $table->unique(['campaign_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_platforms');
    }
};
