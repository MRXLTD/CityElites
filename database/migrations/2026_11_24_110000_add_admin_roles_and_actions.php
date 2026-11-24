<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin roles (null = owner, as every admin was) and the log of what admins did. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('admin_role', 20)->nullable());
        Schema::create('admin_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('admin_name');
            $t->string('action', 80)->index();
            // Kept as words, so a row still says what it was about after that is deleted.
            $t->string('subject_code', 20)->nullable()->index();
            $t->string('subject_label')->nullable();
            $t->jsonb('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('admin_role'));
    }
};
