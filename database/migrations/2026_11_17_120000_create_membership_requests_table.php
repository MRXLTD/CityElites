<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // creator | brand
            $table->string('status', 20)->default('pending')->index(); // pending | waitlisted | approved | declined
            $table->string('email')->index();
            $table->string('name');
            $table->string('handle', 60)->nullable(); // creators: the username they ask for
            $table->string('business_name')->nullable();
            $table->jsonb('details'); // city, why, socials, niches, website, registration number...
            $table->string('proof_path')->nullable(); // private disk: audience statistics screenshot
            $table->string('ip', 45)->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('decision_reason')->nullable();
            $table->text('admin_note')->nullable();

            // Approval sends an invitation. Opening it and choosing a password
            // proves the email address and creates the account.
            $table->string('invite_token_hash', 64)->nullable()->unique();
            $table->timestamp('invite_expires_at')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();
        });

        // One open request per email address.
        DB::statement("CREATE UNIQUE INDEX membership_requests_one_open_per_email ON membership_requests (lower(email)) WHERE status IN ('pending','waitlisted','approved') AND accepted_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_requests');
    }
};
