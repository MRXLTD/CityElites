<?php

use App\Support\Timezones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where a visit takes place decides which day it is there (check-in, reminders). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_locations', fn (Blueprint $t) => $t->string('timezone', 64)->nullable());
        foreach (DB::table('brand_locations')->get(['id', 'latitude', 'longitude', 'country_code']) as $l) {
            DB::table('brand_locations')->where('id', $l->id)->update(['timezone' => Timezones::near((float) $l->latitude, (float) $l->longitude, $l->country_code)]);
        }
    }

    public function down(): void
    {
        Schema::table('brand_locations', fn (Blueprint $t) => $t->dropColumn('timezone'));
    }
};
