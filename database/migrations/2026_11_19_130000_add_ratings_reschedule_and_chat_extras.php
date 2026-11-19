<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restores three features of the original app on the v2 tables:
 *  - blind mutual rating (each side rates once; shown when both have);
 *  - reschedule (one side proposes another date of the same invitation,
 *    the other accepts or declines);
 *  - chat location and file attachments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collaborations', function (Blueprint $table) {
            $table->boolean('brand_rates_creator')->nullable();
            $table->timestamp('brand_rated_at')->nullable();
            $table->boolean('creator_rates_brand')->nullable();
            $table->timestamp('creator_rated_at')->nullable();
            $table->foreignId('proposed_slot_id')->nullable()->constrained('offer_slots')->nullOnDelete();
            $table->foreignId('reschedule_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reschedule_at')->nullable();
        });

        Schema::table('collab_messages', function (Blueprint $table) {
            $table->decimal('attachment_lat', 10, 7)->nullable();
            $table->decimal('attachment_lng', 10, 7)->nullable();
            $table->string('attachment_name', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collab_messages', fn (Blueprint $t) => $t->dropColumn(['attachment_lat', 'attachment_lng', 'attachment_name']));
        Schema::table('collaborations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposed_slot_id');
            $table->dropConstrainedForeignId('reschedule_by_user_id');
            $table->dropColumn(['brand_rates_creator', 'brand_rated_at', 'creator_rates_brand', 'creator_rated_at', 'reschedule_at']);
        });
    }
};
