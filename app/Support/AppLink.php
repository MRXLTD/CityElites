<?php

namespace App\Support;

use App\Domain\Identity\EmailLogins;
use App\Domain\Identity\LoginCodes;
use App\Models\User;

/**
 * The button of an email (user decision 2026-12-30): a page of ours that asks on an iPhone
 * whether to go on in the app or on the site, and goes straight on everywhere else.
 */
class AppLink
{
    /** What costs money is never opened by an email alone: those emails are passed on. */
    private const WITHOUT_LOGIN = ['/settings/plan'];

    /**
     * @param  string  $path  a page of the web app, "/bookings/CXXXX"
     * @param  User|null  $for  whose email it is: the button logs them in (user decision 2026-12-31)
     */
    public static function to(string $path, ?User $for = null): string
    {
        return self::with($path, self::login($path, $for));
    }

    /** The same login behind every link of one email: it works once. */
    public static function login(string $path, ?User $for): ?string
    {
        return in_array(parse_url($path, PHP_URL_PATH), self::WITHOUT_LOGIN, true) ? null : app(EmailLogins::class)->for($for);
    }

    public static function with(string $path, ?string $login): string
    {
        $scheme = LoginCodes::appSchemes()[0] ?? null;
        $path = '/'.ltrim($path, '/');
        if ($scheme === null && $login === null) {
            return url($path);
        }

        return url('/open').'?to='.str_replace('%2F', '/', rawurlencode($path)).($scheme === null ? '' : '&app='.rawurlencode($scheme)).($login === null ? '' : '&login='.$login);
    }
}
