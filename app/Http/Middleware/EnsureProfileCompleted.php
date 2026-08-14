<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfileCompleted
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        /*
         * Only authenticated users with verified email + OTP
         * are subject to the profile completion requirement.
         */
        if ($user && $user->account_status === 1) {

            /*
             * Influencer profile completion.
             */
            if (
                $user->account_type === 'influencer' &&
                ! $user->influencerProfile?->profile_completed_at
            ) {

                /*
                 * Allow the Complete Profile page and every step of the
                 * influencer onboarding flow itself.
                 */
                if ($request->routeIs('profile.complete', 'influencer.onboarding.*')) {
                    return $next($request);
                }

                /*
                 * Allow the main menu to remain accessible.
                 */
                if ($request->routeIs('menu.main')) {
                    return $next($request);
                }

                /*
                 * Everything else is redirected to
                 * Complete Profile.
                 */
                return redirect()
                    ->route('profile.complete')
                    ->with(
                        'app_error',
                        'Please complete your profile before continuing.'
                    );
            }

            /*
             * Brand profile completion.
             */
            if (
                $user->account_type === 'brand' &&
                ! $user->brandProfile?->profile_completed_at
            ) {

                /*
                 * Allow every step of the brand onboarding flow itself.
                 */
                if ($request->routeIs('brand.onboarding.*')) {
                    return $next($request);
                }

                /*
                 * Allow the main menu to remain accessible.
                 */
                if ($request->routeIs('menu.main')) {
                    return $next($request);
                }

                /*
                 * Everything else is redirected to the
                 * brand onboarding location step.
                 */
                return redirect()
                    ->route('brand.onboarding.location')
                    ->with(
                        'app_error',
                        'Please complete your profile before continuing.'
                    );
            }
        }

        return $next($request);
    }
}