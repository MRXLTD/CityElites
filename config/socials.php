<?php

/*
| Follower-count crawler (App\Domain\Social): our own scrapers of each
| platform's public, logged-out profile page. A platform with a working
| scraper is "crawled": its count can't be typed and is 0 until verified.
| Instagram and X block this server's datacenter IP: they come from Bright
| Data's Web Scraper API when it is set up, else through the residential
| proxy (X also needs a real browser), else not at all.
*/
return [
    // Master switch (phpunit turns it off; feature tests turn it on with Http::fake).
    'enabled' => (bool) env('SOCIALS_ENABLED', true),

    // A looked-up handle is reused for this long (also caps re-saves of one handle).
    'fresh_hours' => (int) env('SOCIALS_FRESH_HOURS', 20),

    // Most page fetches per platform per day (daily run + immediate lookups).
    'daily_limits' => [
        'youtube' => (int) env('SOCIALS_LIMIT_YOUTUBE', 1500),
        'tiktok' => (int) env('SOCIALS_LIMIT_TIKTOK', 800),
        'facebook' => (int) env('SOCIALS_LIMIT_FACEBOOK', 400),
        'instagram' => (int) env('SOCIALS_LIMIT_INSTAGRAM', 400),
        'x' => (int) env('SOCIALS_LIMIT_X', 300),
    ],

    // Pause between two fetches in the daily run (be polite, avoid blocks).
    'delay_ms' => (int) env('SOCIALS_DELAY_MS', 2500),

    // Crawls a creator can trigger per hour (signup, profile saves).
    'immediate_per_hour' => (int) env('SOCIALS_IMMEDIATE_PER_HOUR', 10),

    'timeout' => 20,

    // Residential exit for instagram/x: Webshare (webshare.io, residential
    // plan). Plain HTTP proxy at p.webshare.io:80; the IP is chosen by the
    // username: {user}-{country}-rotate = a new IP per request (Instagram),
    // {user}-{country}-{session} = one IP for a session (each X render).
    // SOCIALS_PROXY_URL overrides it with any fixed proxy, e.g. our own relay
    // (bin/relay, socks5h://127.0.0.1:1080) or http://user:pass@host:port.
    'proxy' => [
        'url' => env('SOCIALS_PROXY_URL'),
        'webshare' => [
            // The proxy username from the dashboard, WITHOUT -rotate / -1 suffixes.
            'username' => env('SOCIALS_WEBSHARE_USERNAME'),
            'password' => env('SOCIALS_WEBSHARE_PASSWORD'),
            // Exit country (ISO code, lower case); blank = anywhere. US keeps pages
            // in English and out of EU cookie-consent walls.
            'country' => env('SOCIALS_WEBSHARE_COUNTRY', 'us'),
            'host' => env('SOCIALS_WEBSHARE_HOST', 'p.webshare.io'),
            'port' => (int) env('SOCIALS_WEBSHARE_PORT', 80),
        ],
        'platforms' => array_values(array_filter(explode(',', (string) env('SOCIALS_PROXY_PLATFORMS', 'instagram,x')))),
    ],

    // Bright Data Web Scraper API (brightdata.com; pay per successful record).
    // Used for these platforms whenever an API key is set; it wins over the
    // proxy. Dataset ids are Bright Data's "Profiles - collect by URL" ones.
    'brightdata' => [
        'api_key' => env('SOCIALS_BRIGHTDATA_API_KEY'),
        'platforms' => array_values(array_filter(explode(',', (string) env('SOCIALS_BRIGHTDATA_PLATFORMS', 'instagram,x')))),
        'datasets' => [
            'instagram' => env('SOCIALS_BRIGHTDATA_DATASET_INSTAGRAM', 'gd_l1vikfch901nx3by4'),
            'x' => env('SOCIALS_BRIGHTDATA_DATASET_X', 'gd_lwxmeb2u1cniijd7t4'),
        ],
        'base_url' => env('SOCIALS_BRIGHTDATA_BASE_URL', 'https://api.brightdata.com/datasets/v3'),
        // A paid count is reused this long before the nightly run buys it again
        // (a creator's own profile save still looks it up at once).
        'fresh_hours' => (int) env('SOCIALS_BRIGHTDATA_FRESH_HOURS', 168),
        // /scrape waits up to a minute itself; then a 202 snapshot is polled this long.
        'timeout' => (int) env('SOCIALS_BRIGHTDATA_TIMEOUT', 75),
        'wait_seconds' => (int) env('SOCIALS_BRIGHTDATA_WAIT_SECONDS', 90),
    ],

    // X is rendered by headless Chromium (tools/browser/scrape-x.mjs).
    'browser' => [
        'node' => env('SOCIALS_NODE_BIN', '/opt/plesk/node/24/bin/node'),
        'script' => base_path('tools/browser/scrape-x.mjs'),
        'browsers_path' => base_path('tools/browser/.browsers'),
        // Kept Chromium profile: X's script bundles come from its cache instead
        // of being bought again through the proxy on every render.
        'profile_dir' => storage_path('app/socials/x-browser'),
    ],

    // Sandbox: made-up stable counts, no network ("nobody*" handles do not exist).
    'fake' => (bool) env('SOCIALS_FAKE', false),
];
