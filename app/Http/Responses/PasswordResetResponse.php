<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;

/**
 * Fortify's own default redirects to route('login') with a 'status'
 * session key — this app's toasts only ever read app_success/app_error/
 * app_warning (see layouts/app.blade.php), so that flash would silently
 * go unseen, and 'login' isn't a real page here anyway (Fortify::
 * loginView() redirects it straight to '/'). Same custom-binding
 * precedent as LoginResponse — go to '/' directly with this app's own
 * flash key.
 */
class PasswordResetResponse implements PasswordResetResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => 'Password reset successfully.']);
        }

        return redirect('/')->with('app_success', 'Password updated — log in with your new password.');
    }
}
