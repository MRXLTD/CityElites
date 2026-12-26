<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * What each admin role may do, by route name. Owner: everything. Manager:
 * everything about members and bookings, not Settings or other admins.
 * Support: requests to join, the inbox and bookings, and reading the rest.
 */
final class AdminRoles
{
    public const LABELS = ['owner' => 'Owner', 'manager' => 'Manager', 'support' => 'Support'];

    public const HELP = [
        'owner' => 'Everything, including plans and payments, Settings, brand levels and admin accounts.',
        'manager' => 'Members, invitations and bookings, and free months for a brand. No prices, no Settings, no admin accounts.',
        'support' => 'Requests to join, the inbox, reports and bookings. Reads the rest, changes nothing there.',
    ];

    /** Their own sign-in security is everyone's. */
    private const EVERYONE = ['admin.dashboard', 'admin.security.*', 'admin.two-factor.*', 'admin.locations.search'];

    private const OWNER_ONLY = ['admin.settings.*', 'admin.texts.*', 'admin.errors.*', 'admin.health.*', 'admin.brand-levels.*', 'admin.plans.*', 'admin.users.store', 'admin.users.role', 'admin.users.two-factor.reset'];

    private const SUPPORT_CHANGES = ['admin.membership.*', 'admin.contact.*', 'admin.support.*', 'admin.reports.*', 'admin.collaborations.*', 'admin.collab-messages.*'];

    public static function allows(User $admin, string $route, bool $reading = true, mixed $target = null): bool
    {
        $role = $admin->adminRole();

        if ($role === 'owner' || Str::is(self::EVERYONE, $route)) {
            return true;
        }
        if (Str::is(self::OWNER_ONLY, $route)) {
            return false;
        }
        // Another admin's account is the owner's business.
        if ($target instanceof User && $target->account_type === 'admin' && ! $target->is($admin)) {
            return false;
        }
        if ($role === 'manager') {
            return true;
        }

        return $reading || Str::is(self::SUPPORT_CHANGES, $route) && ! in_array($route, ['admin.membership.destroy', 'admin.reports.suspend'], true);
    }
}
