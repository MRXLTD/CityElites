<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A message changed twice within one second (sent, then unsent) has to reach the other side twice. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE collab_messages ALTER COLUMN created_at TYPE timestamp(6), ALTER COLUMN updated_at TYPE timestamp(6)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE collab_messages ALTER COLUMN created_at TYPE timestamp(0), ALTER COLUMN updated_at TYPE timestamp(0)');
    }
};
