<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advertisement content review: the brand can send a delivery back with a
 * note (as the original app's "request changes"); the creator resubmits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collaborations', function (Blueprint $t) {
            $t->text('changes_note')->nullable();
            $t->timestamp('changes_requested_at')->nullable();
            $t->unsignedSmallInteger('delivery_rounds')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('collaborations', function (Blueprint $t) {
            $t->dropColumn(['changes_note', 'changes_requested_at', 'delivery_rounds']);
        });
    }
};
