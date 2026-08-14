<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('influencer_social_accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('influencer_profile_id')
                ->constrained('influencer_profiles')
                ->cascadeOnDelete();

            $table->string('platform', 20);

            $table->string('username', 255);

            $table->unsignedInteger('following_count');

            $table->timestamps();

            $table->unique([
                'influencer_profile_id',
                'platform',
            ]);

            $table->index('platform');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('influencer_social_accounts');
    }
};