<?php

namespace App\Http\Middleware;

use App\Domain\Words\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whoever asks is answered in their language: the one of their account, else
 * the one chosen on this phone or in this browser, which stays when they log
 * out. A language that is switched off or gone is English. The admin speaks English.
 */
class SpeakTheirLanguage
{
    public const HEADER = 'X-Language';

    /** Set by the website, so never encrypted (bootstrap/app.php). */
    public const COOKIE = 'language';

    public function handle(Request $request, Closure $next): Response
    {
        if (AdminSession::isAdmin($request)) {
            return $next($request);
        }
        // With one language there is nothing to find out.
        if (count(Language::active()) > 1) {
            $here = $request->header(self::HEADER) ?? $request->cookie(self::COOKIE);
            $here = is_string($here) ? $here : null;
            $member = $request->user('sanctum') ?? $request->user();
            if ($member !== null && $member->language === null && $here !== null && $here !== Language::ENGLISH && isset(Language::active()[$here])) {
                // Chosen before they had an account, or before they logged in for the first time.
                $member->forceFill(['language' => $here])->save();
            }
            app()->setLocale(Language::orEnglish($member?->language ?? $here));
        }

        return $next($request);
    }
}
