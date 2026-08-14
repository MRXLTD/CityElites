<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_locations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_profile_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('formatted_address');
            $table->string('address_line1')->nullable();
            $table->string('city')->nullable();
            $table->string('admin_area')->nullable();
            $table->string('country')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('postal_code')->nullable();

            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->string('provider')->default('locationiq');
            $table->string('external_id')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_locations');
    }
};
