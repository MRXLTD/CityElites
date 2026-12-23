<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brands' membership levels: names and requirements an admin can change at
 * any time (a brand's level is worked out when it is shown, never stored).
 * Plus a level an admin fixed for one brand, as creators already have.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_levels', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 40);
            $table->unsignedSmallInteger('min_rated')->default(0);
            $table->unsignedSmallInteger('min_score')->default(0);
            $table->unsignedSmallInteger('min_partners')->default(0);
            $table->unsignedSmallInteger('no_cancel_months')->nullable();
            $table->unsignedSmallInteger('active_months')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });

        $now = now();
        $rows = [
            ['member', 'Member', 0, 0, 0, null, null],
            ['patron', 'Patron', 5, 80, 3, null, null],
            ['signature', 'Signature', 15, 88, 8, null, null],
            ['city_elite', 'City Elite', 30, 95, 15, 6, 6],
        ];
        foreach ($rows as $i => [$key, $name, $rated, $score, $partners, $cancel, $active]) {
            DB::table('brand_levels')->insert([
                'key' => $key, 'name' => $name, 'min_rated' => $rated, 'min_score' => $score, 'min_partners' => $partners,
                'no_cancel_months' => $cancel, 'active_months' => $active, 'position' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->string('status_override', 40)->nullable();
            $table->timestamp('status_override_at')->nullable();
            $table->foreignId('status_override_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_override_by');
            $table->dropColumn(['status_override', 'status_override_at']);
        });
        Schema::dropIfExists('brand_levels');
    }
};
