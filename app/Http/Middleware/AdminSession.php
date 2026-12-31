<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin has a login of its own (user decision 2026-12-31): a session of its
 * own, in a cookie browsers send to /admin alone. Whoever is logged in there can
 * look at the website as a guest or as a member at the same time, and logging
 * out on one side changes nothing on the other. Runs before the session starts.
 */
class AdminSession
{
    public function handle(Request $request, Closure $next): Response
    {
        // What .env says, kept once: tests ask for both sides in one process.
        config(['session.member' => config('session.member') ?? ['cookie' => config('session.cookie'), 'path' => config('session.path')]]);
        $member = config('session.member');
        $admin = self::isAdmin($request);

        config(['session.cookie' => $admin ? $member['cookie'].'-admin' : $member['cookie'], 'session.path' => $admin ? '/admin' : $member['path']]);
        app('session')->driver()->setName(config('session.cookie'));
        if ($admin) {
            // A member who stays logged in on the website is nobody here.
            $request->cookies->remove(Auth::guard('web')->getRecallerName());
        }

        return $next($request);
    }

    public static function isAdmin(Request $request): bool
    {
        return $request->is('admin', 'admin/*');
    }
}
