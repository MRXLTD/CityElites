<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The club is for approved members (account_status 2). Until then an account
 * can sign in, see that it is waiting, and be deleted; nothing else.
 */
class EnsureApprovedMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->account_type !== 'admin' && ! $user->isApproved()) {
            return response()->json(['error' => ['code' => 'membership_pending', 'message' => w('Your membership has not been approved yet.')]], 403);
        }

        return $next($request);
    }
}
