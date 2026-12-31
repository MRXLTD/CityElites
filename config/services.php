<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'locationiq' => [
        'key' => env('LOCATIONIQ_KEY'),
        // Sandbox only: canned results instead of the metered API (bin/browse).
        'fake' => (bool) env('LOCATIONIQ_FAKE', false),
    ],

    // Admin → Texts: the button beside a translation (Cloud Translation API, v2).
    'google_translate' => [
        'key' => env('GOOGLE_TRANSLATE_KEY'),
        'fake' => (bool) env('GOOGLE_TRANSLATE_FAKE', false),
    ],

    // The iPhone app's URL schemes (comma-separated). A login link
    // always offers the app through one of these (user decision 2026-12-31); any other scheme is
    // refused; without any the link signs in on the web.
    'ios' => [
        'url_schemes' => env('IOS_URL_SCHEMES', ''),
    ],

    // Push to iPhones, straight to Apple. Blank = nothing is sent and the app says so.
    // The key is the .p8 file's text on one line, with \n for its line breaks.
    'apns' => [
        'key' => env('APNS_KEY'),
        'key_id' => env('APNS_KEY_ID'),
        'team_id' => env('APNS_TEAM_ID'),
        'bundle_id' => env('APNS_BUNDLE_ID'),
    ],

    // What brands pay their plans with. Admin → Plans connects it and fills in the
    // webhook's secret. Blank = plans are shown and nobody can pay yet.
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // Stripe works out the VAT that is in our prices, once "Stripe Tax" is set up in the account.
        'tax' => (bool) env('STRIPE_TAX', false),
        // Sandbox only: an account that lives in the cache and pays at once (bin/browse).
        'fake' => (bool) env('STRIPE_FAKE', false),
    ],

    // Web push. Blank keys = push disabled (no prompt, nothing sent).
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL')),
    ],

];
