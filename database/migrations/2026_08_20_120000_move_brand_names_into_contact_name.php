<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A brand account's registration/edit forms used to collect a
     * generic "Name" (users.name) ALONGSIDE brand_profiles.contact_name
     * — two name-shaped fields that meant the same thing for a brand
     * (the actual person behind the account), reported as "double work"
     * and removed. Every existing brand's users.name value — originally
     * typed in as "Full Name" at registration, which was always really a
     * contact person's name, never the business's — moves into
     * contact_name wherever contact_name hasn't already been set some
     * other way (never overwrites a real value someone already entered
     * there). users.name itself stays NOT NULL at the DB level (Fortify
     * default), so it's then re-synced to
     * COALESCE(contact_name, business_name) for every brand row —
     * matching the convention CreateNewUser/AccountSettingsController/
     * Admin\UserController now all follow going forward — rather than
     * left holding a value no UI can edit or display again.
     */
    public function up(): void
    {
        // Raw Postgres UPDATE ... FROM rather than the query builder's
        // join-update support — that translates joined updates into a
        // `ctid IN (subquery)` form on Postgres, which leaves the joined
        // table out of scope for the SET clause entirely (verified via a
        // real QueryException while writing this). This app is
        // Postgres-only (see CLAUDE.md), so there's no portability need
        // to work around here.
        DB::statement('
            UPDATE brand_profiles bp
            SET contact_name = u.name
            FROM users u
            WHERE u.id = bp.user_id AND bp.contact_name IS NULL
        ');

        DB::statement("
            UPDATE users u
            SET name = COALESCE(bp.contact_name, bp.business_name)
            FROM brand_profiles bp
            WHERE bp.user_id = u.id AND u.account_type = 'brand'
        ");
    }

    public function down(): void
    {
        // Intentionally irreversible — there's no way to tell a
        // contact_name that pre-existed this migration apart from one
        // backfilled by it, and blanking every brand's contact_name back
        // out would destroy real data entered after this ran.
    }
};
