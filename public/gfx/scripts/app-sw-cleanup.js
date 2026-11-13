/*
 * Unregisters every Service Worker except the push-only /push-sw.js, and clears any Cache Storage entries for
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
 * file. This runs early and unconditionally, every page load, to make
 * sure no stale registration can ever linger again — cheap and
 * idempotent when there's nothing to clean up.
 */
if ('serviceWorker' in navigator) {
    /*
     * custom.js's own registration attempt (described above) has no
     * .catch() on its `.register(...).then(...)` chain, so that 404 was
     * always surfacing as a real, uncaught "Uncaught (in promise)
     * TypeError: ServiceWorker script ... encountered an error during
     * installation" in the console on every fresh page load — harmless
     * in effect (nothing was ever left registered, thanks to the
     * cleanup below), but real console noise nobody asked for. Patched
     * here, before custom.js's own `window.addEventListener('load', ...)`
     * callback (which is what actually calls .register()) can ever run —
     * this file loads first, and custom.js's own call is deferred until
     * the native `load` event, which always fires well after every
     * script here has already executed. Returns a resolved promise
     * carrying a harmless `update()` no-op, matching the shape custom.js
     * expects from a real ServiceWorkerRegistration.
     */
    //
    // Exception: the app's own push-only worker (/push-sw.js, registered
    // by app-push.js) is allowed through and never unregistered — it has
    // no fetch handler, so it can't cause the problem described below.
    var PUSH_SW_PATH = '/push-sw.js';
    var nativeRegister = navigator.serviceWorker.register.bind(navigator.serviceWorker);

    window.APP_PUSH_SW_PATH = PUSH_SW_PATH;

    navigator.serviceWorker.register = function (scriptUrl, options) {
        if (new URL(scriptUrl, window.location.href).pathname === PUSH_SW_PATH) {
            return nativeRegister(scriptUrl, options);
        }

        return Promise.resolve({ update: function () {} });
    };

    function isPushWorker(worker) {
        return !!worker && new URL(worker.scriptURL).pathname === PUSH_SW_PATH;
    }

    navigator.serviceWorker.getRegistrations().then(function (registrations) {
        registrations.forEach(function (registration) {
            var worker = registration.active || registration.waiting || registration.installing;

            if (!isPushWorker(worker)) {
                registration.unregister();
            }
        });
    }).catch(function () {
        /* Nothing to do if this fails — no worse off than not trying. */
    });

    /*
     * unregister() above does NOT release control of THIS ALREADY-LOADED
     * page — per the Service Worker spec, it only prevents that worker
     * from controlling FUTURE navigations. A page that was already being
     * served by a worker when it loaded keeps that worker as its own
     * .controller for the rest of THIS page's lifetime regardless of
     * unregistering it moments later. navigator.serviceWorker.controller
     * is non-null precisely when that's what happened here — i.e. this
     * exact load was inherited from the stale worker described in the
     * big comment above, on whichever specific device/browser it managed
     * to register on however long ago.
     *
     * Root-caused live: reported as "Turbo Drive's fade transition
     * doesn't play, it just flicks to the new page" on mobile Safari AND
     * mobile Firefox on the same iPhone (both WebKit under the hood on
     * iOS — Apple requires it — so one shared cause, not two separate
     * bugs), while every desktop browser was unaffected. Confirmed via
     * "does it go blank for a split second" — yes — which is the
     * signature of a REAL full-page navigation, not Turbo's own
     * (blank-free) custom render simply missing its animation. Traced
     * into turbo.umd.js itself (BrowserAdapter#reload, called whenever a
     * visit's fetch() comes back with a SystemStatusCode of
     * networkFailure/timeoutFailure/contentTypeMismatch): Turbo
     * silently abandons its own XHR-driven navigation and falls back to
     * a plain `window.location.href = ...` — which is indistinguishable
     * from Turbo never having intercepted the click at all, and skips
     * every fade/DOMContentLoaded-redispatch/once-patch mechanism this
     * app depends on. A leftover service worker from this app's
     * pre-Laravel AppKit-demo era, still resident and still controlling
     * that one phone's Safari/Firefox tabs from a much earlier visit, is
     * exactly the kind of thing that can intercept Turbo's fetch() and
     * hand back a response Turbo doesn't recognize as valid HTML,
     * tripping this exact fallback — desktop was never exposed to that
     * old registration attempt, so it never hits this path at all.
     *
     * One real, forced reload sheds the stale controller for good: the
     * fresh load that follows is served with the worker already
     * unregistered above, so nothing controls it, and every subsequent
     * Turbo visit for the rest of that session behaves normally.
     * Guarded by sessionStorage so this can only ever fire once per tab
     * even if a controller unexpectedly survives the reload — this must
     * never become a reload loop.
     */
    if (navigator.serviceWorker.controller && !isPushWorker(navigator.serviceWorker.controller) && !sessionStorage.getItem('InfluencerApp-SwControlledReload')) {
        sessionStorage.setItem('InfluencerApp-SwControlledReload', '1');
        window.location.reload();
    }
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
