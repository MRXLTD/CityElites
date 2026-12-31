<?php

namespace App\Http\Middleware;

use App\Domain\Words\Words;
use App\Http\Controllers\SpaController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every answer to the web app says which build is published: a page opened
 * before a publish gets the new one with the next page its member goes to
 * (user decision 2026-12-30), and so it does when an admin publishes texts. The iPhone app (bearer tokens) has versions of its own.
 */
class TellWebBuild
{
    public const HEADER = 'X-Web-Build';

    /** For the iPhone app: the language it is answered in and how often that was published. */
    public const WORDS = 'X-Words';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->bearerToken() === null && ($build = SpaController::build()) !== null) {
            $response->headers->set(self::HEADER, $build.'~'.Words::stamp());
        } elseif ($request->bearerToken() !== null || $request->hasHeader(SpeakTheirLanguage::HEADER)) {
            $response->headers->set(self::WORDS, Words::stamp());
        }

        return $response;
    }
}
