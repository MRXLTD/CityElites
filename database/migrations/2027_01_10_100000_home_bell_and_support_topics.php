<?php

use App\Domain\Identity\Languages;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What 0.19.0 needs (user decisions 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        // The languages a creator makes content in, from a list.
        Schema::table('influencer_profiles', fn (Blueprint $table) => $table->jsonb('languages')->nullable());
        // What a brand is about.
        Schema::create('brand_content_niches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_niche_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['brand_profile_id', 'content_niche_id']);
        });
        // What a Support request is about.
        Schema::table('support_tickets', fn (Blueprint $table) => $table->string('topic', 30)->nullable());

        // What creators typed as their languages becomes the list; "Travelling to" is no longer asked.
        foreach (DB::table('profile_abouts')->join('influencer_profiles as p', 'p.user_id', '=', 'profile_abouts.user_id')->whereNotNull('details')->get(['p.id', 'p.user_id', 'profile_abouts.details']) as $row) {
            $details = json_decode((string) $row->details, true) ?: [];
            $codes = Languages::read((string) ($details['languages'] ?? ''));
            if ($codes !== []) {
                DB::table('influencer_profiles')->where('id', $row->id)->update(['languages' => json_encode($codes)]);
            }
            unset($details['languages'], $details['travel']);
            DB::table('profile_abouts')->where('user_id', $row->user_id)->update(['details' => $details === [] ? null : json_encode($details)]);
        }

        // One city each: their home stays.
        DB::statement('DELETE FROM influencer_locations l USING influencer_locations home
            WHERE home.influencer_profile_id = l.influencer_profile_id AND (home.sort_order, home.id) < (l.sort_order, l.id)');

        // Support has its own page again.
        DB::statement("UPDATE app_notifications SET url = replace(url, '/inbox/T', '/me/support/T') WHERE url ~ '^/inbox/T[A-Z]{4}$'");

        // No card number begins with 0 or 2.
        User::query()->whereRaw("card_number ~ '^[02]'")->each(function (User $user) {
            $user->forceFill(['card_number' => null])->save();
            $user->cardNumber();
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', fn (Blueprint $table) => $table->dropColumn('topic'));
        Schema::dropIfExists('brand_content_niches');
        Schema::table('influencer_profiles', fn (Blueprint $table) => $table->dropColumn('languages'));
    }
};
