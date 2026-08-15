/*
 * Unregisters any Service Worker + clears any Cache Storage entries for
 * this origin, unconditionally, on every page load.
 *
 * custom.js (vendor, off-limits to edit — see CLAUDE.md) unconditionally
 * attempts navigator.serviceWorker.register('products/appkit/v25/_service-
 * worker.js', ...) on every page load — a leftover path from the original
 * AppKit demo template. That file has never existed anywhere in this
 * Laravel app (public/ has no products/ directory at all), so a FRESH
 * browser's registration attempt just 404s harmlessly. But if a service
 * worker from that path — or any other — ever successfully registered
 * for this origin at any earlier point (e.g. testing against the
 * original unmodified AppKit template files before this became a Laravel
 * app, or the file briefly existing during early setup), it stays
 * resident in that browser indefinitely, silently intercepting fetches
 * and potentially serving cached/stale CSS and JS forever after —
 * completely independent of and invisible to any file edit made here,
 * however correct. That's a uniquely hard class of bug to diagnose from
 * the server side: every fix can look like it "didn't work" when the
 * real issue is the browser never even asked the server for the new
 * file. This runs early (loaded right after the DOMContentLoaded-once
 * patch, before Turbo) and unconditionally, every page load, to make
 * sure no stale registration can ever linger again — cheap and
 * idempotent when there's nothing to clean up.
 */
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(function (registrations) {
        registrations.forEach(function (registration) {
            registration.unregister();
        });
    }).catch(function () {
        /* Nothing to do if this fails — no worse off than not trying. */
    });
}

if (window.caches && caches.keys) {
    caches.keys().then(function (keys) {
        keys.forEach(function (key) {
            caches.delete(key);
        });
    }).catch(function () {
        /* Same as above. */
    });
}
