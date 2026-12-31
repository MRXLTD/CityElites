<?php

namespace App\Http\Middleware;

use App\Domain\Site\Maintenance;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While the club is closed only what an admin needs to come in stays open, and what our partners tell us. */
class ClosedForNow
{
    private const OPEN = [
        'admin', 'admin/*', 'login', 'login/*', 'logout', 'password/*', 'sanctum/*', 'manifest.webmanifest', 'mail-font.woff2', 'app-sandbox/*',
        'api/v1/auth/*', 'api/v1/session', 'api/v1/stripe/webhook', 'api/v1/errors',
    ];

    /** They are logged in at /admin, which leaves a pass for the website while it is closed. */
    private function isAdmin(Request $request): bool
    {
        $id = $request->cookie(EnsureAdminConfinement::PASS);

        return is_string($id) && User::query()->whereKey((int) $id)->where('account_type', 'admin')->whereNull('suspended_at')->exists();
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(self::OPEN) || ! Maintenance::isOn() || $this->isAdmin($request)) {
            return $next($request);
        }
        // Both apps know the word and show the page of the same name; the header is for the website's script.
        $headers = ['Retry-After' => '60', 'X-Closed' => '1', 'Cache-Control' => 'no-store'];

        return $request->is('api/*')
            ? response()->json(['error' => ['code' => 'closed', 'message' => w('We’ll be right back. The club is closed for a short moment.'), 'context' => (object) []]], 503, $headers)
            : response()->view('errors.503', [], 503, $headers);
    }
}
