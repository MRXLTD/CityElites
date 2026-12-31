<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What of an invoice went back, and why it was cancelled or tried again shows at Stripe. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_invoices', function (Blueprint $table) {
            $table->unsignedInteger('refunded_cents')->default(0)->after('total_cents');
            $table->index('issued_at');
        });
    }

    public function down(): void
    {
        Schema::table('brand_invoices', function (Blueprint $table) {
            $table->dropIndex(['issued_at']);
            $table->dropColumn('refunded_cents');
        });
    }
};
