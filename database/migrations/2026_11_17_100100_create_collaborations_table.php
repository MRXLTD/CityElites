<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collaborations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_slot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('influencer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('requested')->index();
            $table->string('initiated_by', 20)->default('influencer');
            $table->unsignedSmallInteger('party_size')->default(1);
            $table->text('intro_note')->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason', 255)->nullable();

            // Proof of delivery
            $table->string('delivery_url', 500)->nullable();
            $table->text('delivery_note')->nullable();

            // Visit pass (QR token + PIN), short-lived
            $table->string('pass_token', 64)->nullable();
            $table->string('pass_pin', 4)->nullable();
            $table->timestamp('pass_expires_at')->nullable();

            $table->timestamps();

            $table->index(['offer_slot_id', 'status']);
        });

        // One active request per creator per invitation. Terminal states free the slot.
        DB::statement(
            "CREATE UNIQUE INDEX collaborations_one_active_per_offer ON collaborations (offer_id, influencer_profile_id) ".
            "WHERE status IN ('requested','waitlisted','confirmed','checked_in','delivered','disputed')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborations');
    }
};
