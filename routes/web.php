<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AppSettingsController;
use App\Http\Controllers\BrandApplicationController;
use App\Http\Controllers\BrandOnboardingController;
use App\Http\Controllers\BrandProfileController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignDiscoveryController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\InfluencerProfileController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\InfluencerOnboardingController;
use App\Http\Controllers\SharePictureController;
use App\Http\Controllers\SpaController;
use App\Http\Controllers\ThemePreferenceController;
use App\Http\Controllers\UsernameOnboardingController;
use App\Http\Controllers\VisitController;

// Web app manifest — dynamic so the installed name follows APP_NAME.
// Needed for "Add to Home Screen", which iOS requires before web push.
Route::get('/manifest.webmanifest', function () {
    return response()->json([
        'name' => config('app.name'),
        'short_name' => config('app.name'),
        'id' => '/',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#000000',
        'theme_color' => '#000000',
        'icons' => [
            ['src' => asset('favicon.ico'), 'sizes' => '16x16 32x32', 'type' => 'image/x-icon'],
            ['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
            ['src' => asset('icon-192-maskable.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => asset('icon-512-maskable.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('manifest');

// The emails' typeface, from here and not from Google: reading an email tells
// nobody else about it. Mail apps load it from an origin of their own, so any may.
Route::get('/mail-font.woff2', fn () => response()->file(resource_path('fonts/plus-jakarta-sans-latin.woff2'), [
    'Content-Type' => 'font/woff2',
    'Access-Control-Allow-Origin' => '*',
    'Cache-Control' => 'public, max-age=31536000',
]))->withoutMiddleware('web')->name('mail-font');

// v2 React app at the site root. Real asset files (public/app/assets) are served
// directly by the web server; these paths fall back to its index.html.
// Old numeric links (/bookings/12/pass, /discover/7) → public codes; old
// /members/{username} profile links → /{username}; Discover's old /explore
// address → /discover.
Route::get('/{section}/{id}/{rest?}', [\App\Http\Controllers\LinkRedirectController::class, 'numeric'])
    ->where(['section' => 'explore|discover|invitations|bookings|requests|inbox', 'id' => '[0-9]+', 'rest' => 'pass']);
Route::get('/explore/{rest?}', [\App\Http\Controllers\LinkRedirectController::class, 'explore'])->where('rest', '.*');
Route::get('/members/{username}', [\App\Http\Controllers\LinkRedirectController::class, 'member'])->where('username', '[a-z0-9-]+');

// The sandbox serves its own build (SPA_BUILD_PATH), assets included.
if (config('app.spa_build')) {
    Route::get('/app-sandbox/assets/{path}', [SpaController::class, 'asset'])->where('path', '.*');
}

// The picture of a link preview (Site\LinkPreview).
Route::get('/share/{code}.jpg', SharePictureController::class)->where('code', '[BEM][A-Z]{4}')->middleware('throttle:120,1')->name('share.picture');

foreach (['/', '/how-it-works', '/download', '/about', '/contact', '/terms', '/privacy', '/login', '/login/link/{token}', '/join', '/join/{any}', '/welcome/{token}', '/activate', '/activate/{any}', '/password/forgot', '/password/reset/{token}', '/discover', '/discover/{any}', '/card', '/club', '/invitations', '/invitations/{any}', '/bookings', '/bookings/{any}', '/requests', '/requests/{any}', '/inbox', '/inbox/{any}', '/scan', '/house', '/house/{any}', '/me', '/me/{any}', '/activity', '/settings', '/settings/{any}', '/gallery', '/emails/{any}', '/team/{token}'] as $spaPath) {
    $route = Route::get($spaPath, SpaController::class)->where('any', '.*');
    if ($spaPath === '/login') {
        $route->name('login');
    }
}

Route::get('/classic', function () {
    $user = auth()->user();

    /*
     * A fully verified + onboarded user has nothing to do at the root
     * marketing URL — send them straight to /dashboard instead. This
     * route's own `profile.completed` middleware has already redirected
     * anyone with an INCOMPLETE profile to onboarding before this closure
     * ever runs, so account_status === 1 here always means "fully
     * onboarded", not just "verified".
     */
    if ($user && $user->account_status === 1) {
        return redirect()->route('dashboard');
    }

    return view('home.guest');
})->middleware('profile.completed')->name('home');

Route::get('/menu/main', function () {
    $user = auth()->user();

    // Influencer: users.name is the person's own name (consistent across
    // both account types, see CLAUDE.md's "Brand onboarding" entry).
    // Brand: the contact person's name isn't what identifies the account
    // day-to-day, the business is — brand_profiles.business_name.
    // Guests only reach this route directly (the sidebar trigger itself
    // is @auth-only in layouts/app.blade.php), so this is a defensive
    // fallback, not an expected path.
    $sidebarTitle = 'Influencer App';
    $sidebarImageUrl = null;

    if ($user) {
        $sidebarTitle = $user->account_type === 'brand'
            ? ($user->brandProfile?->business_name ?? $user->name)
            : $user->name;

        // menu-main.blade.php falls back to vendor's own bg-6 stock
        // background whenever this resolves to null (no photo uploaded
        // yet on either side).
        $sidebarImageUrl = $user->account_type === 'brand'
            ? $user->brandProfile?->profileImageUrl()
            : $user->influencerProfile?->profileImageUrl();
    }

    return view('components.menu-main', [
        'sidebarTitle' => $sidebarTitle,
        'sidebarImageUrl' => $sidebarImageUrl,
    ]);
})->name('menu.main');

Route::middleware('auth')->group(function () {

    Route::post('/verification/verify', [
        EmailVerificationController::class,
        'verify',
    ])->name('verification.verify');

    Route::post('/verification/resend', [
        EmailVerificationController::class,
        'resend',
    ])->middleware('throttle:email-code')->name('verification.resend');

    // Everything below requires OTP-verified email (account_status >= 1).
    // An unverified user hitting any of these is bounced back to '/',
    // which renders the blocking OTP sheet — see EnsureEmailVerified for
    // why this has to be enforced server-side, not just via the sheet's
    // own auto-open script.
    Route::middleware('email.verified')->group(function () {

        Route::post('/onboarding/about-you', [
            InfluencerOnboardingController::class,
            'updateAboutYou',
        ])->name('influencer.onboarding.about-you');

        Route::post('/onboarding/photo', [
            InfluencerOnboardingController::class,
            'uploadProfileImage',
        ])->name('influencer.onboarding.profile-image');

        Route::get('/locations/search', [
            LocationController::class,
            'search',
        ])->name('locations.search');

        Route::post('/preferences/theme', [
            ThemePreferenceController::class,
            'update',
        ])->name('preferences.theme');

        Route::middleware('profile.completed')->group(function () {

            // The bottom-nav's first tab, for both account types — moved out
            // of the '/' closure above so '/' can stay a pure guest/marketing
            // URL. Guests never reach this (blocked by the outer `auth`
            // middleware, redirected to '/' per bootstrap/app.php's
            // redirectGuestsTo('/')); an authenticated-but-unverified user is
            // bounced back to '/' explicitly below, same as the old combined
            // closure used to do via its own guest-view fallback.
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

            // The literal first step of onboarding for both account
            // types — see UsernameOnboardingController and
            // EnsureProfileCompleted's new username_selected_at gate,
            // which redirects here before either the influencer or brand
            // branch below gets a chance to run.
            Route::get('/onboarding/username', [
                UsernameOnboardingController::class,
                'edit',
            ])->name('onboarding.username.edit');

            Route::get('/onboarding/username/check', [
                UsernameOnboardingController::class,
                'check',
            ])->name('onboarding.username.check');

            Route::post('/onboarding/username', [
                UsernameOnboardingController::class,
                'update',
            ])->name('onboarding.username.update');

            Route::get('/profile/complete', [
                ProfileController::class,
                'complete',
            ])->name('profile.complete');

            Route::get('/account', [
                AccountSettingsController::class,
                'edit',
            ])->name('account.edit');

            Route::get('/app-settings', [
                AppSettingsController::class,
                'edit',
            ])->name('app-settings.edit');

            Route::post('/account/profile', [
                AccountSettingsController::class,
                'updateProfile',
            ])->name('account.profile.update');

            Route::post('/account/username', [
                AccountSettingsController::class,
                'updateUsername',
            ])->name('account.username.update');

            Route::post('/account/email', [
                AccountSettingsController::class,
                'requestEmailChange',
            ])->middleware('throttle:email-code')->name('account.email.request');

            Route::post('/account/email/verify', [
                AccountSettingsController::class,
                'verifyEmailChange',
            ])->name('account.email.verify');

            Route::delete('/account/email', [
                AccountSettingsController::class,
                'cancelEmailChange',
            ])->name('account.email.cancel');

            Route::post('/account/socials', [
                AccountSettingsController::class,
                'updateSocials',
            ])->name('account.socials.update');

            Route::post('/account/locations', [
                AccountSettingsController::class,
                'updateLocations',
            ])->name('account.locations.update');

            Route::delete('/account', [
                AccountSettingsController::class,
                'destroy',
            ])->name('account.destroy');

            Route::get('/onboarding/socials', [
                InfluencerOnboardingController::class,
                'socials',
            ])->name('influencer.onboarding.socials');

            Route::post('/onboarding/socials', [
                InfluencerOnboardingController::class,
                'updateSocials',
            ])->name('influencer.onboarding.socials.update');

            Route::get('/onboarding/content', [
                InfluencerOnboardingController::class,
                'content',
            ])->name('influencer.onboarding.content');

            Route::post('/onboarding/content', [
                InfluencerOnboardingController::class,
                'updateContent',
            ])->name('influencer.onboarding.content.update');

            Route::get('/onboarding/location', [
                BrandOnboardingController::class,
                'location',
            ])->name('brand.onboarding.location');

            Route::get('/onboarding/location/search', [
                BrandOnboardingController::class,
                'searchLocation',
            ])->middleware('throttle:geocode')->name('brand.onboarding.location.search');

            Route::post('/onboarding/location', [
                BrandOnboardingController::class,
                'addLocation',
            ])->name('brand.onboarding.location.add');

            Route::delete('/onboarding/location/{brandLocation}', [
                BrandOnboardingController::class,
                'destroyLocation',
            ])->name('brand.onboarding.location.destroy');

            Route::post('/onboarding/profile-image', [
                BrandOnboardingController::class,
                'uploadProfileImage',
            ])->name('brand.onboarding.profile-image');

            Route::post('/onboarding/complete', [
                BrandOnboardingController::class,
                'complete',
            ])->name('brand.onboarding.complete');

            // The legacy Discover moved aside: /discover is the React app's.
            Route::get('/classic/discover', [
                CampaignDiscoveryController::class,
                'index',
            ])->name('campaigns.discover');

            Route::get('/classic/discover/search', [
                CampaignDiscoveryController::class,
                'search',
            ])->name('campaigns.search');

            Route::get('/campaigns/{campaign}/details', [
                ApplicationController::class,
                'show',
            ])->name('campaigns.details');

            Route::post('/applications', [
                ApplicationController::class,
                'store',
            ])->name('applications.store');

            Route::get('/offers', [
                ApplicationController::class,
                'index',
            ])->name('offers.index');

            Route::get('/offers/{application}', [
                ApplicationController::class,
                'applicationDetail',
            ])->name('offers.show');

            Route::delete('/offers/{application}', [
                ApplicationController::class,
                'cancel',
            ])->name('offers.cancel');

            Route::patch('/offers/{application}/status', [
                ApplicationController::class,
                'updateStatus',
            ])->name('offers.update-status');

            Route::get('/campaigns', [
                CampaignController::class,
                'index',
            ])->name('brand.campaigns.index');

            Route::post('/campaigns', [
                CampaignController::class,
                'store',
            ])->name('brand.campaigns.store');

            Route::post('/campaigns/cover-image', [
                CampaignController::class,
                'uploadCoverImage',
            ])->name('brand.campaigns.cover-image.upload');

            Route::get('/campaigns/{campaign}/edit', [
                CampaignController::class,
                'edit',
            ])->name('brand.campaigns.edit');

            Route::put('/campaigns/{campaign}', [
                CampaignController::class,
                'update',
            ])->name('brand.campaigns.update');

            Route::post('/campaigns/{campaign}/toggle-status', [
                CampaignController::class,
                'toggleStatus',
            ])->name('brand.campaigns.toggle-status');

            Route::delete('/campaigns/{campaign}', [
                CampaignController::class,
                'destroy',
            ])->name('brand.campaigns.destroy');

            Route::get('/campaigns/{campaign}/offers', [
                OfferController::class,
                'index',
            ])->name('brand.campaigns.offers.index');

            Route::post('/campaigns/{campaign}/offers', [
                OfferController::class,
                'store',
            ])->name('brand.campaigns.offers.store');

            Route::get('/campaigns/{campaign}/offers/{offer}/edit', [
                OfferController::class,
                'edit',
            ])->name('brand.campaigns.offers.edit');

            Route::put('/campaigns/{campaign}/offers/{offer}', [
                OfferController::class,
                'update',
            ])->name('brand.campaigns.offers.update');

            Route::get('/applications', [
                BrandApplicationController::class,
                'index',
            ])->name('brand.applications.index');

            Route::get('/applications/{application}', [
                BrandApplicationController::class,
                'show',
            ])->name('brand.applications.show');

            Route::patch('/applications/{application}/status', [
                BrandApplicationController::class,
                'updateStatus',
            ])->name('brand.applications.update-status');

            Route::delete('/applications/{application}', [
                BrandApplicationController::class,
                'cancel',
            ])->name('brand.applications.cancel');

            Route::get('/influencers/{influencerProfile}/campaigns', [
                InfluencerProfileController::class,
                'campaigns',
            ])->name('brand.influencers.campaigns');

            Route::post('/influencers/{influencerProfile}/invite', [
                InfluencerProfileController::class,
                'invite',
            ])->name('brand.influencers.invite');

            Route::get('/chats', [
                ChatController::class,
                'index',
            ])->name('chats.index');

            Route::get('/notifications/poll', [
                NotificationController::class,
                'poll',
            ])->name('notifications.poll');

            Route::get('/notifications', [
                NotificationController::class,
                'index',
            ])->name('notifications.index');

            // Web push opt-in for this device (app-push.js).
            Route::post('/push/subscriptions', [
                PushSubscriptionController::class,
                'store',
            ])->middleware('throttle:30,1')->name('push.subscriptions.store');

            Route::delete('/push/subscriptions', [
                PushSubscriptionController::class,
                'destroy',
            ])->middleware('throttle:30,1')->name('push.subscriptions.destroy');

            Route::post('/preferences/notifications', [
                NotificationPreferenceController::class,
                'update',
            ])->name('preferences.notifications');

            Route::get('/chats/list-updates', [
                ChatController::class,
                'listUpdates',
            ])->name('chats.list-updates');

            Route::get('/chats/{conversation}', [
                ChatController::class,
                'show',
            ])->name('chats.show');

            Route::post('/chats/{conversation}/messages', [
                ChatController::class,
                'store',
            ])->name('chats.messages.store');

            Route::patch('/chats/{conversation}/messages/{message}', [
                ChatController::class,
                'updateMessage',
            ])->name('chats.messages.update');

            Route::delete('/chats/{conversation}/messages/{message}', [
                ChatController::class,
                'destroyMessage',
            ])->name('chats.messages.destroy');

            Route::post('/chats/{conversation}/attachments', [
                ChatController::class,
                'attach',
            ])->name('chats.attachments.store');

            Route::get('/chats/{conversation}/poll', [
                ChatController::class,
                'poll',
            ])->name('chats.poll');

            Route::get('/chats/{conversation}/messages/older', [
                ChatController::class,
                'olderMessages',
            ])->name('chats.messages.older');

            Route::post('/applications/{application}/visit/propose', [
                VisitController::class,
                'propose',
            ])->name('visits.propose');

            Route::post('/visits/{visit}/accept', [
                VisitController::class,
                'accept',
            ])->name('visits.accept');

            Route::post('/visits/{visit}/cancel', [
                VisitController::class,
                'cancel',
            ])->name('visits.cancel');

            Route::post('/visits/{visit}/decline-reschedule', [
                VisitController::class,
                'declineReschedule',
            ])->name('visits.decline-reschedule');

            Route::post('/visits/{visit}/generate-code', [
                VisitController::class,
                'generateCode',
            ])->name('visits.generate-code');

            Route::post('/visits/{visit}/complete', [
                VisitController::class,
                'complete',
            ])->middleware('throttle:visit-code')->name('visits.complete');

            Route::post('/visits/{visit}/rate', [
                VisitController::class,
                'rate',
            ])->name('visits.rate');

            Route::post('/visits/{visit}/content/submit', [
                VisitController::class,
                'submitContent',
            ])->name('visits.content.submit');

            Route::post('/visits/{visit}/content/review', [
                VisitController::class,
                'reviewContent',
            ])->name('visits.content.review');

            Route::get('/visits/{visit}', [
                VisitController::class,
                'show',
            ])->name('visits.show');
        });
    });
});

// The admin environment — deliberately its own file (routes/admin.php,
// self-contained with its own auth/email.verified middleware group)
// rather than nested inside the groups above, matching how little it
// shares with the rest of the app (see EnsureAdminConfinement, the
// global middleware that actually keeps the two apart in both
// directions). Must be required before the /{username} catch-all below,
// same reasoning as every other route in this file.
require __DIR__.'/admin.php';

// v2 React app (built into public/app by bin/publish-app). Deep links fall back to
// its index.html; real asset files are served directly by the web server.
// Old /app/... links keep working: send them to the same path at the root.
Route::get('/app/{path?}', fn (?string $path = null) => redirect('/'.ltrim((string) $path, '/')))->where('path', '.*')->name('app');

// Public profile pages — bare /{username}, no /u/ prefix and no @ (that's
// reserved for a future mentions/tagging feature, not URL styling) —
// deliberately OUTSIDE the auth group above: a profile page works like a
// normal public profile (LinkedIn/Instagram-style), viewable by a guest
// as well as any logged-in user. PublicProfileController resolves the
// username and dispatches to BrandProfileController/
// InfluencerProfileController, both of which already handle the guest/
// self/other-type distinctions themselves.
//
// MUST stay the LAST route in this file: it's a bare single-segment
// catch-all shape, and Laravel matches routes in registration order —
// every other single-segment path above (dashboard, discover, campaigns,
// applications, offers, chats, login, register, ...) needs to win its
// own match first. User::generateUsernameFrom() additionally guards
// against a real username ever colliding with one of those in the first
// place (see its RESERVED_USERNAMES list) — the ordering here is the
// second, structural half of that same protection, not a substitute for
// it: it's what keeps a mistakenly-missing reserved-word entry (or a
// pre-existing username predating this list) from ever shadowing a real
// route, even though the list is what should prevent the collision from
// ever being generated to begin with.
Route::get('/classic/{username}', [PublicProfileController::class, 'legacy'])->name('profiles.legacy');

Route::get('/{username}', [
    PublicProfileController::class,
    'show',
])->name('profiles.show');
