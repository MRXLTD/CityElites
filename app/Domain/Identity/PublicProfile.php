<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * "Public profile" in Your profile (user decision 2026-12-31): switched off, visitors
 * who aren't signed in learn no more than that there is one. Members and brands see
 * every profile, whatever it says. What cannot be seen by anybody is "currently not
 * available", the same words for every reason.
 */
final class PublicProfile
{
    /** Whether this profile keeps something from whoever is looking. */
    public static function hidesFrom(User $user, ?User $viewer): bool
    {
        return ! $user->guests_see_profile && $viewer?->id !== $user->id && ! self::isMember($viewer);
    }

    /**
     * Users whose name and photo the viewer may read in a list.
     *
     * @param  Builder<User>  $users
     */
    public static function scope(Builder $users, ?User $viewer): void
    {
        if (! self::isMember($viewer)) {
            $users->where('guests_see_profile', true);
        }
    }

    /** The answer to a visitor: neither a name nor a photo in it. */
    public static function refuse(): never
    {
        throw new HttpResponseException(response()->json(['error' => ['code' => 'profile_private', 'message' => w('This profile is private. Log in to see it.')]], 403));
    }

    /**
     * Blocked, paused, suspended, cancelled or waiting for our approval: there is one, but
     * not now, and never why (user decision 2026-12-31). A 404 is for nobody at all.
     */
    public static function unavailable(): never
    {
        throw new HttpResponseException(response()->json(['error' => ['code' => 'profile_unavailable', 'message' => w('This profile is currently not available.')]], 403));
    }

    /** Whoever still waits for our approval is a visitor here. */
    private static function isMember(?User $viewer): bool
    {
        return $viewer !== null && $viewer->isApproved() && $viewer->suspended_at === null;
    }
}
