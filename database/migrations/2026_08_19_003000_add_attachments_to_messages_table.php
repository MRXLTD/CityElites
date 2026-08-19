<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat attachments — File, Photo, Camera, Location (theme-source/
 * page-chat.html's #menu-upload sheet, minus Video which wasn't asked
 * for). A message is now either a plain text message (body set,
 * attachment_type null — unchanged from before) or an attachment
 * message (body null, attachment_type one of file/photo/location) — the
 * two aren't mutually exclusive at the DB level (nothing stops both
 * being set) but the app never sends both together. File/Photo store a
 * real uploaded file under storage/app/public/chat-attachments/ (the
 * SAME public disk + symlink campaign cover images already use, no new
 * storage:link needed); Location stores plain lat/lng, no file.
 */
return new class extends Migration
{
    public function up(): void
    {
        // body was NOT NULL — an attachment-only message has no text.
        DB::statement('ALTER TABLE messages ALTER COLUMN body DROP NOT NULL');

        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_type')->nullable()->after('body');
            $table->string('attachment_path')->nullable()->after('attachment_type');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->unsignedBigInteger('attachment_size')->nullable()->after('attachment_name');
            $table->decimal('attachment_lat', 10, 7)->nullable()->after('attachment_size');
            $table->decimal('attachment_lng', 10, 7)->nullable()->after('attachment_lat');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn([
                'attachment_type',
                'attachment_path',
                'attachment_name',
                'attachment_size',
                'attachment_lat',
                'attachment_lng',
            ]);
        });

        DB::statement('ALTER TABLE messages ALTER COLUMN body SET NOT NULL');
    }
};
