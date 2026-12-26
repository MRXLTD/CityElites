<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerified
{
    /** An account that never confirmed its email address (status 0) has no pages beyond the first. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->account_status < 1) {
            return redirect('/');
        }

        return $next($request);
    }
}
