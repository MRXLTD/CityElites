<?php

namespace App\Support;

use App\Domain\Identity\LoginCodes;

/**
 * The button of an email (user decision 2026-12-30): a page of ours that asks on an iPhone
 * whether to go on in the app or on the site, and goes straight on everywhere else.
 */
class AppLink
{
    /** @param  string  $path a page of the web app, "/bookings/CXXXX" */
    public static function to(string $path): string
    {
        $scheme = LoginCodes::appSchemes()[0] ?? null;
        $path = '/'.ltrim($path, '/');

        return $scheme === null ? url($path) : url('/open').'?to='.str_replace('%2F', '/', rawurlencode($path)).'&app='.rawurlencode($scheme);
    }
}
