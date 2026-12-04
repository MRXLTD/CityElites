<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The site moved domain: stored absolute photo links in notifications still
 * named the old host. Point every one at this install's APP_URL (whatever
 * host it was written under). Safe to re-run after any later domain move.
 */
return new class extends Migration
{
    public function up(): void
    {
        $base = rtrim((string) config('app.url'), '/');
        if ($base === '' || ! Schema::hasTable('app_notifications')) {
            return;
        }

        DB::update(
            "UPDATE app_notifications
                SET image_url = ? || regexp_replace(image_url, '^https?://[^/]+', '')
              WHERE image_url ~ '^https?://[^/]+/storage/'
                AND image_url NOT LIKE ?",
            [$base, $base.'/%'],
        );
    }

    public function down(): void
    {
        // Nothing to undo: the links point at the current host either way.
    }
};
