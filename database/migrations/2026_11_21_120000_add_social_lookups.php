<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per (platform, lower-cased handle): the last crawl result,
        // shared by every account using that handle.
        Schema::create('social_lookups', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('handle', 255);
            $table->unsignedBigInteger('followers')->nullable();
            $table->string('status', 20); // ok | not_found | error
            $table->string('error', 255)->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamp('checked_at');
            $table->timestamp('retry_after')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'handle']);
        });

        Schema::table('influencer_social_accounts', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('influencer_social_accounts', fn (Blueprint $t) => $t->dropColumn('verified_at'));
        Schema::dropIfExists('social_lookups');
    }
};
