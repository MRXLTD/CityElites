/*
 * Neuters AppKit's own bundled Swup AJAX-page-transition engine before
 * custom.js ever gets a chance to construct it.
 *
 * bootstrap.min.js (loaded immediately before this file) isn't just
 * Bootstrap — its UMD wrapper also bundles the third-party Swup library
 * wholesale and unconditionally assigns `window.Swup`/`window.
 * SwupPreloadPlugin` the moment it executes. custom.js's own
 * DOMContentLoaded handler then unconditionally does
 * `new Swup({containers:['#page'], linkSelector: '...', ...})` — a real
 * leftover from the original AppKit demo template's own AJAX-based SPA
 * router, from before this app adopted Turbo Drive as its actual
 * navigation layer. It was never disabled, and — because custom.js's
 * DOMContentLoaded handler is redispatched (and therefore re-runs) on
 * every Turbo navigation, per this app's own established mechanism — a
 * FRESH Swup instance, with its own document-level click listener, gets
 * constructed again on every single page visit, stacking indefinitely
 * for the rest of the session.
 *
 * Swup's own `linkSelector` (`a:not(.external-link):not(.default-link):
 * not([href^="https"]):not([href^="http"]):not([data-gallery])`)
 * matches nearly every internal relative-href link in this app —
 * meaning it was racing Turbo Drive for the SAME click on almost every
 * navigation the whole time. Root-caused live from two symptoms this
 * collision explains together: a notification link's click changing the
 * URL bar without ever actually rendering the destination conversation,
 * and a matching browser console error — `Uncaught TypeError: can't
 * access property "classList", document.getElementById(...) is null`,
 * thrown from inside Swup's own transition code
 * (`document.getElementById("preloader").classList.remove(...)`) — since
 * Turbo's own `removeStalePreloader()` (app-turbo.js) already strips
 * #preloader from every Turbo-rendered page before it's ever inserted,
 * so Swup's assumption that #preloader still exists is never true after
 * even one real Turbo navigation.
 *
 * Nothing in this app's own code (grepped app-theme.js/app-turbo*.js/
 * app-feedback.js/app-notifications.js and every .blade.php file) reads
 * `swup:pageView` or otherwise depends on Swup actually working, and
 * custom.js's own `.menu-hider` setup (the one other thing wired near
 * the `new Swup(...)` call) runs unconditionally regardless of Swup, so
 * there is nothing to preserve here — this is a pure leftover.
 *
 * custom.js/bootstrap.min.js are vendor and off-limits to edit directly
 * (see CLAUDE.md) — this instead overwrites the two globals with
 * harmless no-op constructors, loaded after bootstrap.min.js (which is
 * what defines the real ones) and before custom.js (which is what
 * constructs one) in layouts/app.blade.php, so the overwrite is always
 * in place before it matters. `new Swup(...)`/`new SwupPreloadPlugin()`
 * then just build empty, inert objects — no click listener, no fetch, no
 * #page swapping, no #preloader access.
 */
window.Swup = function () {};
window.SwupPreloadPlugin = function () {};
