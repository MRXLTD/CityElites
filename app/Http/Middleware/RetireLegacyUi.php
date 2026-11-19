<?php

namespace App\Http\Middleware;

use App\Models\Offer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The legacy Blade/AppKit screens are retired: the React app is the only UI.
 * Their URLs (bookmarks, old emails, push notifications, stored notification
 * links) redirect to the matching place in the new app; their form/AJAX
 * endpoints answer 404. The code stays in the repo for reference and is
 * reachable only where LEGACY_UI=true (the bin/browse sandbox, the tests).
 *
 * Still served until the new app has them: brand location setup
 * (/onboarding/location, linked from the Desk) and its photo/complete steps.
 */
class RetireLegacyUi
{
    /** Path regex => destination in the new app (GET). Checked in order. */
    private const MAP = [
        '#^/classic$#' => '/',
        '#^/register$#' => '/join',
        '#^/forgot-password$#' => '/password/forgot',
        '#^/dashboard$#' => '/',
        '#^/profile/complete$#' => '/',
        '#^/menu/main$#' => '/',
        '#^/discover(/.*)?$#' => '/explore',
        '#^/campaigns/\d+/details$#' => '/explore',
        '#^/campaigns(/.*)?$#' => '/invitations',
        '#^/offers(/.*)?$#' => '/bookings',
        '#^/applications(/.*)?$#' => '/requests',
        '#^/visits(/.*)?$#' => '/bookings',
        '#^/chats(/.*)?$#' => '/inbox',
        '#^/notifications$#' => '/activity',
        '#^/account(/.*)?$#' => '/me/account',
        '#^/app-settings$#' => '/settings',
        '#^/influencers/\d+/.*$#' => '/',
        '#^/onboarding/(username|about-you|socials|content|photo)(/.*)?$#' => '/',
    ];

    /** Legacy endpoints that are not pages: 404 when retired. */
    private const ENDPOINTS = '#^/(notifications/poll|chats/list-updates|discover/search|locations/search|applications|visits/\d+.*|offers/\d+.*|chats/\d+.*|campaigns.*|account.*|influencers/\d+/.*|onboarding/(username|about-you|socials|content|photo).*|preferences/theme|preferences/notifications|verification/.*)$#';

    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.legacy_ui')) {
            return $next($request);
        }

        $path = '/'.ltrim($request->path(), '/');

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            if (! $request->expectsJson() && ($to = self::destinationFor($path)) !== null) {
                // A reset link keeps its ?email= for the new screen.
                if (str_starts_with($to, '/password/reset/') && $request->getQueryString()) {
                    $to .= '?'.$request->getQueryString();
                }

                return redirect($to, 301);
            }
            if ($request->expectsJson() && preg_match(self::ENDPOINTS, $path)) {
                abort(404);
            }

            return $next($request);
        }

        if (preg_match(self::ENDPOINTS, $path)) {
            abort(404);
        }

        return $next($request);
    }

    /** Where a legacy URL lives in the new app, or null if it is not a legacy URL. */
    public static function destinationFor(string $path): ?string
    {
        // The one legacy URL with a direct counterpart: a brand's own offer.
        if (preg_match('#^/campaigns/\d+/offers/(\d+)(/edit)?$#', $path, $m)) {
            $code = Offer::query()->whereKey((int) $m[1])->value('code');

            return $code ? "/invitations/{$code}" : '/invitations';
        }
        if (preg_match('#^/classic/([a-z0-9-]+)$#', $path, $m)) {
            return '/'.$m[1];
        }
        // Reset links already emailed by the legacy flow.
        if (preg_match('#^/reset-password/([^/]+)$#', $path, $m)) {
            return '/password/reset/'.$m[1];
        }
        foreach (self::MAP as $pattern => $to) {
            if (preg_match($pattern, $path)) {
                return $to;
            }
        }

        return null;
    }
}
