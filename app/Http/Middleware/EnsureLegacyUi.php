<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages about the retired app exist only where it is still served (LEGACY_UI=true). */
class EnsureLegacyUi
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('app.legacy_ui'), 404);

        return $next($request);
    }
}
