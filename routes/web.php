<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LinkRedirectController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SharePictureController;
use App\Http\Controllers\SpaController;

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
Route::get('/{section}/{id}/{rest?}', [LinkRedirectController::class, 'numeric'])
    ->where(['section' => 'explore|discover|invitations|bookings|requests|inbox', 'id' => '[0-9]+', 'rest' => 'pass']);
Route::get('/explore/{rest?}', [LinkRedirectController::class, 'explore'])->where('rest', '.*');
Route::get('/members/{username}', [LinkRedirectController::class, 'member'])->where('username', '[a-z0-9-]+');

// The sandbox serves its own build (SPA_BUILD_PATH), assets included.
if (config('app.spa_build')) {
    Route::get('/app-sandbox/assets/{path}', [SpaController::class, 'asset'])->where('path', '.*');
}

// The picture of a link preview (Site\LinkPreview).
Route::get('/share/{code}.jpg', SharePictureController::class)->where('code', '[BEM][A-Z]{4}')->middleware('throttle:120,1')->name('share.picture');

foreach (['/', '/how-it-works', '/download', '/about', '/contact', '/terms', '/privacy', '/login', '/login/link/{token}', '/join', '/join/{any}', '/access', '/open', '/activate', '/activate/{any}', '/password/forgot', '/password/reset/{token}', '/discover', '/discover/{any}', '/card', '/club', '/invitations', '/invitations/{any}', '/invitations/{any}/edit', '/bookings', '/bookings/{any}', '/requests', '/requests/{any}', '/past/{any}', '/inbox', '/inbox/{any}', '/scan', '/house', '/house/{any}', '/me', '/me/{any}', '/activity', '/notifications', '/settings', '/settings/{any}', '/gallery', '/emails/{any}', '/team/{token}'] as $spaPath) {
    $route = Route::get($spaPath, SpaController::class)->where('any', '.*');
    if ($spaPath === '/login') {
        $route->name('login');
    }
}

// Push on this browser: with the session, so that logging out takes the device off.
Route::middleware(['auth', 'email.verified', 'throttle:30,1'])->group(function () {
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
});

// Addresses the first version of the app had, as they stand in old emails and bookmarks.
Route::redirect('/register', '/join', 301);
Route::redirect('/forgot-password', '/password/forgot', 301);

// The admin's pages, kept apart from the app by EnsureAdminConfinement. Before the
// /{username} catch-all, like everything else here.
require __DIR__.'/admin.php';

// v2 React app (built into public/app by bin/publish-app). Deep links fall back to
// its index.html; real asset files are served directly by the web server.
// Old /app/... links keep working: send them to the same path at the root.
Route::get('/app/{path?}', fn (?string $path = null) => redirect('/'.ltrim((string) $path, '/')))->where('path', '.*')->name('app');

// Public profiles, for guests too. The last route: a bare /{username} takes whatever
// no other has. Every first segment above is also in User::RESERVED_USERNAMES.
Route::get('/{username}', [PublicProfileController::class, 'show'])->name('profiles.show');
