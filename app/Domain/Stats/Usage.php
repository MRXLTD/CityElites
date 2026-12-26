<?php

namespace App\Domain\Stats;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * What our own statistics are counted from (user decision 2026-12-25: on our
 * server, no cookies, no outside company): how often the website was opened by
 * people who aren't signed in, as plain numbers, and on which days a member
 * used the app. How long the days are kept: Membership\Retention.
 */
final class Usage
{
    /** Where on the website a visit begins. */
    public const PLACES = ['home' => 'Home page', 'profiles' => 'A profile', 'invitations' => 'An invitation', 'join' => 'The application', 'site' => 'Another page of the website', 'app' => 'The login or the app'];

    /** Search engines, link previews, monitors, scripts. */
    private const ROBOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|skype|embedly|monitor|uptime|pingdom|lighthouse|headless|curl|wget|python|okhttp|go-http|java\/|libwww|scan/i';

    /** A page opened from outside by somebody who isn't signed in. Later pages of the same visit don't load anew. */
    public static function visit(Request $request): void
    {
        $agent = (string) $request->userAgent();
        $from = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! $request->isMethod('GET') || $request->user() !== null || $agent === '' || preg_match(self::ROBOTS, $agent) === 1
            || $from === $request->getHost() || str_contains((string) $request->headers->get('sec-purpose', $request->headers->get('purpose')), 'prefetch')) {
            return;
        }
        $place = self::place('/'.ltrim($request->path(), '/'));
        defer(fn () => DB::statement('INSERT INTO site_days (day, kind, count) VALUES (?, ?, 1) ON CONFLICT (day, kind) DO UPDATE SET count = site_days.count + 1', [today()->toDateString(), $place]));
    }

    /** A member opened the app: the day, once. `$login` is the person, whichever brand they work for. */
    public static function day(User $login): void
    {
        if ($login->account_type !== 'admin') {
            defer(fn () => DB::table('member_days')->insertOrIgnore(['user_id' => $login->id, 'day' => today()->toDateString()]));
        }
    }

    private static function place(string $path): string
    {
        return match (true) {
            $path === '/' => 'home',
            Str::is(['/join', '/join/*'], $path) => 'join',
            Str::is(['/discover/*'], $path) => 'invitations',
            in_array($path, ['/how-it-works', '/download', '/about', '/contact', '/terms', '/privacy'], true) => 'site',
            preg_match('#^/[a-z0-9][a-z0-9._-]*$#', $path) === 1 && ! in_array(ltrim($path, '/'), User::reservedUsernames(), true) => 'profiles',
            default => 'app',
        };
    }
}
