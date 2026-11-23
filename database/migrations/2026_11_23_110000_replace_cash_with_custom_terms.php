<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Cash deals are off for now (compliance): the platform must not be the
 * middleman for money. Invitations are either complimentary or carry the
 * brand's own written terms (`custom`). Cash and "both" invitations become
 * custom, keeping the words the brand wrote; the cash amount is cleared so
 * no figure is shown or kept anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->text('custom_terms')->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE offers SET
                custom_terms = NULLIF(TRIM(BOTH E'\n' FROM CONCAT_WS(E'\n\n', NULLIF(TRIM(comped_description), ''), NULLIF(TRIM(cash_description), ''))), ''),
                payment_type = 'custom'
            WHERE payment_type IN ('cash', 'both')
        SQL);
        DB::statement("UPDATE offers SET custom_terms = 'Terms to be agreed directly with the brand.' WHERE payment_type = 'custom' AND custom_terms IS NULL");
        DB::statement("UPDATE offers SET payment_type = 'comped' WHERE payment_type IS NULL");
        DB::statement('UPDATE offers SET cash_amount = NULL, cash_description = NULL');
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('custom_terms');
        });
    }
};
