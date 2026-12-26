<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The admin's announcements to members, and what the health page looks at (user decision 2026-12-25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body');
            $table->string('url')->nullable();
            // all, creators, brands
            $table->string('audience', 20);
            $table->boolean('as_update')->default(true);
            $table->boolean('as_push')->default(false);
            $table->boolean('as_email')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Sent in parts: the last person who has it.
            $table->unsignedBigInteger('reached_user_id')->default(0);
            $table->unsignedInteger('recipients')->default(0);
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('job_runs', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->timestamp('ran_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->unsignedInteger('seconds')->nullable();
            $table->string('problem', 500)->nullable();
        });
        // Nothing is late that was due before anybody looked.
        DB::table('job_runs')->insert(['name' => 'watched-since', 'ran_at' => now()]);
        // How many emails left, and how many did not, day by day.
        Schema::create('email_days', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_days');
        Schema::dropIfExists('job_runs');
        Schema::dropIfExists('announcements');
    }
};
