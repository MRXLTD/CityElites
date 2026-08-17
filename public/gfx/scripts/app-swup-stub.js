/*
 * Must load before custom.js (vendor, off-limits to edit — see CLAUDE.md).
 *
 * custom.js unconditionally tries to initialize a page-transition library
 * called Swup near the very end of its DOMContentLoaded callback:
 *   const swup = new Swup({ ..., plugins: [new SwupPreloadPlugin()], ... });
 * Neither `Swup` nor `SwupPreloadPlugin` is ever actually loaded anywhere
 * in this app (confirmed: no such script tag, no such file under public/)
 * — so this throws ReferenceError: SwupPreloadPlugin is not defined,
 * EVERY time custom.js's callback runs.
 *
 * That throw happens immediately before the callback's own final
 * statement, which recreates .menu-hider (the shared backdrop element
 * every .menu sheet's open/close logic depends on) if it's missing —
 * confirmed by actually executing custom.js against a real DOM (jsdom) in
 * this exact sequence, not just reading the source. On a real, single,
 * traditional full page load this was mostly invisible: a SEPARATE,
 * delayed path (custom.js's own data-menu-load fetch handler, ~500ms
 * later) recreates .menu-hider independently, so it eventually existed
 * anyway. Under Turbo Drive, this callback re-runs on every navigation
 * (see layouts/app.blade.php's big <head> comment and app-turbo.js's
 * redispatch), and app-turbo.js removes .menu-hider right before that
 * redispatch specifically so custom.js's own "create if missing" check
 * makes a fresh, listener-free one — but with the synchronous recreation
 * throwing every time, ONLY the delayed 500ms path was ever bringing it
 * back, and anything that tries to open a sheet before that fires (e.g.
 * brand/campaigns/edit.blade.php auto-opening its wizard immediately on
 * page load) finds no .menu-hider and silently does nothing. This is the
 * real explanation for the extended blur/backdrop debugging earlier in
 * this project's history too — an intermittently missing/stale
 * .menu-hider, from a JS exception, not a CSS/compositing problem, which
 * is why CSS-only fixes never fully resolved it.
 *
 * Fix: define both as harmless no-ops before custom.js runs, so the
 * `new Swup(...)`/`new SwupPreloadPlugin()` calls succeed instead of
 * throwing, and the rest of custom.js's callback — including the
 * .menu-hider recreation right after — keeps executing normally. This
 * doesn't enable Swup (its actual page-transition behavior stays fully
 * inert; Turbo already owns navigation in this app), it just stops
 * vendor's own reference to a library that was never included from
 * crashing the callback that runs it.
 */
window.SwupPreloadPlugin = window.SwupPreloadPlugin || function () {};

window.Swup = window.Swup || function () {
    return {
        // custom.js calls document.addEventListener('swup:pageView', ...)
        // separately, not through this instance, so no methods are
        // actually needed here — this only exists so `new Swup(...)`
        // itself doesn't throw.
    };
};
