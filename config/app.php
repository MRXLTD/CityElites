<?php

return [

	/* THEMES */

	'theme_color' => env('APP_THEME_COLOR', 'gray'),

	/*
	 * Google Font family names for headings/body text app-wide (see
	 * layouts/app.blade.php + app-theme.css). Blank = default system font.
	 */
	'font_heading' => env('APP_FONT_HEADING', ''),
	'font_body' => env('APP_FONT_BODY', ''),

	/*
	 * The floor every offer's "Minimum Reach" slider/field can't go
	 * below, app-wide — admin-editable via /admin/settings instead of
	 * hardcoded, since where to set the bar for "influencer" is a
	 * business call that may change as the target audience does.
	 */
	'min_followers_threshold' => (int) env('MIN_FOLLOWER_THRESHOLD', 2000),

	/*
	 * Character length bounds for every free-text "description"-type
	 * field app-wide (campaign description, offer brand brief, cash/
	 * comped payment descriptions) — admin-editable via /admin/settings
	 * instead of hardcoded, same rationale as min_followers_threshold
	 * above. One shared pair rather than a setting per field, by
	 * explicit decision.
	 */
	'description_min_length' => (int) env('DESCRIPTION_MIN_LENGTH', 30),
	'description_max_length' => (int) env('DESCRIPTION_MAX_LENGTH', 500),

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /* One version for the iPhone app, the website and the server (see CHANGELOG.md). */
    'version' => trim((string) file_get_contents(__DIR__.'/../VERSION')),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    | Legacy Blade/AppKit UI. Retired: off everywhere except the bin/browse
    | sandbox and the test suite, where it stays as a reference
    | (App\Http\Middleware\RetireLegacyUi).
    */
    'legacy_ui' => (bool) env('LEGACY_UI', false),

    /*
    | Where the React build lives. Null = public/app (the live build). The
    | bin/browse sandbox points this at its own build so tests never need a
    | live publish.
    */
    'spa_build' => env('SPA_BUILD_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    // The address members write to for help (mail links); falls back to the
    // sender address so no domain is ever written into the code.
    'support_email' => env('SUPPORT_EMAIL') ?: env('MAIL_FROM_ADDRESS'),

    // One line about what this is: under the name wherever a link to us is unfolded (Site\LinkPreview).
    'slogan' => env('APP_SLOGAN') ?: 'Where brands meet influencers.',

    /*
    | The app's page in each store, for the buttons on /download. Empty until
    | the app is listed: the button then says it is coming.
    */
    'stores' => [
        'ios' => env('APP_STORE_URL'),
        'android' => env('GOOGLE_PLAY_URL'),
    ],

    // Whether brands have a status anyone sees (Domain\Collaboration\BrandLevel).
    // Off since 2026-12-23: profiles, invitations and admin show none.
    'brand_statuses' => (bool) env('BRAND_STATUSES', false),

    // Where the nightly database copies are kept (Domain\Ops\DatabaseBackup).
    'backup_path' => storage_path('app/db-backups'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
