<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The first setup, brands that wait for approval, accounts shown to be one's own, reports, blocks and the site's texts (user decisions 2026-12-25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The steps of the first setup this member has confirmed (Setup), when all were, and which terms they accepted then.
            $table->jsonb('setup_done')->nullable();
            $table->timestamp('setup_completed_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('guests_see_profile')->default(true);
            // Null: they log in with a code and never chose one.
            $table->timestamp('password_set_at')->nullable();
        });
        Schema::table('influencer_profiles', fn (Blueprint $table) => $table->date('born_on')->nullable());
        Schema::table('influencer_social_accounts', function (Blueprint $table) {
            $table->timestamp('proven_at')->nullable();
            $table->string('proof_status', 20)->nullable();
            $table->timestamp('proof_checked_at')->nullable();
        });
        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 255)->nullable();
        });
        Schema::table('collaborations', fn (Blueprint $table) => $table->timestamp('ad_labelled_at')->nullable());

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name')->nullable();
            $table->string('reporter_email')->nullable();
            // profile, invitation or conversation; what it was about stays readable once it is gone.
            $table->string('subject', 20);
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->foreignId('collaboration_id')->nullable()->constrained('collaborations')->nullOnDelete();
            $table->string('about')->default('');
            $table->string('reason', 30);
            $table->text('details')->nullable();
            // open, dismissed, warned, removed or suspended.
            $table->string('status', 20)->default('open');
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'blocked_user_id']);
            $table->index('blocked_user_id');
        });

        // The site's own words where an admin changed them; the rest stands in resources/legal.
        Schema::create('site_texts', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('body');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Whoever is a member already only fills in what is missing, and their brand is in.
        DB::table('brand_profiles')->update(['approved_at' => now()]);
        DB::update(<<<'SQL'
            UPDATE users u SET setup_done = done.steps FROM (
                SELECT u.id, to_jsonb(array_remove(ARRAY[
                    CASE WHEN i.profile_image IS NOT NULL THEN 'photo' END,
                    CASE WHEN EXISTS (SELECT 1 FROM influencer_locations l WHERE l.influencer_profile_id = i.id) THEN 'name' END,
                    CASE WHEN i.phone IS NOT NULL THEN 'phone' END
                ], NULL)) AS steps
                FROM users u JOIN influencer_profiles i ON i.user_id = u.id
                UNION ALL
                SELECT u.id, to_jsonb(array_remove(ARRAY[
                    CASE WHEN b.profile_image IS NOT NULL THEN 'photo' END,
                    CASE WHEN EXISTS (SELECT 1 FROM brand_locations l WHERE l.brand_profile_id = b.id) THEN 'location' END,
                    CASE WHEN b.contact_name IS NOT NULL AND b.contact_phone IS NOT NULL THEN 'contact' END
                ], NULL))
                FROM users u JOIN brand_profiles b ON b.user_id = u.id
            ) done WHERE done.id = u.id
        SQL);
        // Made-up members (demo data) have no bio to put a code in, and no birthday.
        DB::table('users')->where('email', 'like', '%.test')->where('account_type', 'influencer')->update(['setup_done' => json_encode(['photo', 'name', 'socials', 'birthday', 'phone']), 'setup_completed_at' => now()]);
        DB::table('users')->where('account_type', 'brand')->whereRaw("(setup_done @> '[\"photo\", \"location\", \"contact\"]' OR email LIKE '%.test')")->update(['setup_done' => json_encode(['photo', 'location', 'contact']), 'setup_completed_at' => now()]);
        // Before codes (18 December 2026) everyone chose a password.
        DB::table('users')->where(fn ($q) => $q->where('account_type', 'admin')->orWhere('created_at', '<', '2026-12-18'))->update(['password_set_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_texts');
        Schema::dropIfExists('blocks');
        Schema::dropIfExists('reports');
        Schema::table('collaborations', fn (Blueprint $table) => $table->dropColumn('ad_labelled_at'));
        Schema::table('brand_profiles', fn (Blueprint $table) => $table->dropColumn(['approved_at', 'declined_at', 'decline_reason']));
        Schema::table('influencer_social_accounts', fn (Blueprint $table) => $table->dropColumn(['proven_at', 'proof_status', 'proof_checked_at']));
        Schema::table('influencer_profiles', fn (Blueprint $table) => $table->dropColumn('born_on'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['setup_done', 'setup_completed_at', 'terms_version', 'terms_accepted_at', 'guests_see_profile', 'password_set_at']));
    }
};
