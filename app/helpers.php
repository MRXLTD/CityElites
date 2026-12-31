<?php

/**
 * Cache-busted static asset URL — appends the file's own last-modified
 * time as a query string (`?v=1755600000`), so a browser that already
 * cached an old copy of e.g. app-theme.js is forced to fetch the new
 * one the next time this page renders, instead of silently keeping the
 * stale version until its own HTTP cache lifetime expires on its own.
 *
 * Added after a real incident: a browser kept running a cached
 * pre-notifications app-theme.js for a full live testing session after
 * that file shipped — it kept polling the old, now-removed
 * `/chats/unread-status` route, 500ing every 3s (falling through to
 * `/chats/{conversation}`'s route-model binding trying to cast
 * "unread-status" as an integer) and never once reaching the new
 * notification poll/banner code at all. This app has no build step
 * (no Mix/Vite asset versioning), so nothing was cache-busting these
 * URLs before this — every one of the local static JS/CSS files under
 * public/gfx needs this, not just the ones involved in that incident,
 * since the same staleness risk applies to any of them after any
 * future edit.
 */
if (! function_exists('asset_v')) {
    function asset_v(string $path): string
    {
        $fullPath = public_path($path);

        $version = file_exists($fullPath) ? filemtime($fullPath) : time();

        return asset($path).'?v='.$version;
    }
}

/**
 * One of the app's own texts, as the admin wrote it, in the language of whoever
 * reads it (Domain\Words\Words). The English text is its name; `{x}` is filled
 * in from $vars. Never put a sentence together from parts: a language may need
 * them in another order.
 *
 * @param  array<string, mixed>  $vars
 */
if (! function_exists('w')) {
    function w(string $text, array $vars = []): string
    {
        return App\Domain\Words\Words::say($text, $vars);
    }
}
