<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route guard for the API: `account.type:brand` or `account.type:influencer`. */
class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        if ($request->user()?->account_type !== $type) {
            return response()->json(['error' => ['code' => 'forbidden', 'message' => w('This is not available for your account type.'), 'context' => (object) ['why' => 'account_type']]], 403);
        }

        return $next($request);
    }
}
