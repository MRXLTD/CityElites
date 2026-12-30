<?php

namespace App\Http\Middleware;

use App\Domain\Team\Acting;
use App\Domain\Team\TeamException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The brand's profile, team, locations and plan are for its managers (user
 * decision 2026-12-30). Staff have everything else; creators have no team.
 */
class EnsureManager
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! Acting::for($request->user())->isManager()) {
            throw TeamException::managersOnly();
        }

        return $next($request);
    }
}
