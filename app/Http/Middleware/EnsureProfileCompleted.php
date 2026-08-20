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
             * Username selection — the literal first step of onboarding
             * for BOTH account types, checked before either branch below.
             * profile_completed_at alone can't distinguish "hasn't chosen
             * a username yet" from "hasn't finished the rest of
             * onboarding yet" (it stays null through this whole wizard),
             * hence the separate username_selected_at field. Scoped to
             * influencer/brand only — admin accounts (created directly
             * via Admin\UserController::store() with a real username set
             * up front, never onboarded, never given username_selected_at)
             * must never be caught here, or they'd redirect-loop.
             */
            if (
                in_array($user->account_type, ['influencer', 'brand'], true)
                && ! $user->username_selected_at
            ) {
                if ($request->routeIs('onboarding.username.*', 'menu.main', 'chats.unread-status')) {
                    return $next($request);
                }

                return redirect()->route('onboarding.username.edit');
            }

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
                 * Allow the global unread-message poll (app-theme.js's
                 * every-3s footer icon poll, registered once per session
                 * and running unconditionally on EVERY page, onboarding
                 * included) through without redirecting — a background
                 * JSON poll 302ing to Complete Profile on every tick
                 * during onboarding is pointless even with no toast
                 * attached to it anymore (see below).
                 */
                if ($request->routeIs('chats.unread-status')) {
                    return $next($request);
                }

                /*
                 * Everything else is redirected to Complete Profile —
                 * silently. No flash toast here (deliberately removed):
                 * it kept resurfacing on unrelated pages/steps despite
                 * several rounds of fixes (allowlisting the background
                 * poll, hiding the footer bar during onboarding,
                 * explicitly forgetting the flash on read) — reported
                 * live as still happening. The redirect itself is enough
                 * to keep an incomplete profile confined to onboarding;
                 * it doesn't need an accompanying error message every
                 * time it fires, including for background/incidental
                 * hits that were never a real user-facing mistake.
                 */
                return redirect()->route('profile.complete');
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
                 * Allow the global unread-message poll through — see the
                 * identical influencer-side check above for why.
                 */
                if ($request->routeIs('chats.unread-status')) {
                    return $next($request);
                }

                /*
                 * Everything else is redirected to the brand onboarding
                 * location step — silently, same reasoning as the
                 * influencer branch above.
                 */
                return redirect()->route('brand.onboarding.location');
            }
        }

        return $next($request);
    }
}