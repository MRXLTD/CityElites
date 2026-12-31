<?php

namespace App\Domain\Site;

use App\Support\Options;
use Illuminate\Support\Carbon;

/**
 * The club closed for a moment (Admin → Settings, user decision 2026-12-30):
 * members and visitors see "We'll be right back" on the website and in the
 * app, admins go on working. Nothing else stops: reminders and jobs run.
 */
final class Maintenance
{
    private const KEY = 'site.closed';

    public static function isOn(): bool
    {
        return self::since() !== null;
    }

    public static function since(): ?Carbon
    {
        $at = Options::get(self::KEY);

        return $at === null ? null : Carbon::parse($at);
    }

    public static function set(bool $on): void
    {
        $on ? Options::set(self::KEY, now()->toIso8601String()) : Options::forget(self::KEY);
    }
}
