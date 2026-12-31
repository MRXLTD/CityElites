<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Languages and every text of the app, written in the admin (user decision 2026-12-30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('name', 60);
            $table->boolean('is_active')->default(false);
            // Goes up with everything published: the apps ask for what is newer than theirs.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        DB::table('languages')->insert(['code' => 'en', 'name' => 'English', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('wordings', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8);
            $table->foreign('language')->references('code')->on('languages')->cascadeOnDelete();
            // The English text as the app was built with it (Words::id()), or one place of it (`@key`).
            $table->text('original');
            $table->text('text');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['language', 'original']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->string('language', 8)->nullable());

        // What was written anew for the website before: by the name of its text, now one place each.
        $website = DB::table('site_texts')->where('key', 'website')->first();
        foreach ((array) json_decode((string) ($website->body ?? '[]'), true) as $name => $text) {
            DB::table('wordings')->insert(['language' => 'en', 'original' => '@'.$name, 'text' => $text, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('site_texts')->where('key', 'website')->delete();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('language'));
        Schema::dropIfExists('wordings');
        Schema::dropIfExists('languages');
    }
};
