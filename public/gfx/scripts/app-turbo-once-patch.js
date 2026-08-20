/*
 * Must be the very first <script> tag in <head>, before Turbo and before
 * every other script — see layouts/app.blade.php for the load order and
 * the fuller explanation of the whole DOMContentLoaded-redispatch
 * mechanism this is part of.
 *
 * The problem this fixes: app-turbo.js re-dispatches a synthetic
 * DOMContentLoaded event on `document` after every Turbo navigation, so
 * that scripts written for a "real full page load" model keep working.
 * That's correct and safe for the small, fixed set of global scripts
 * (bootstrap.min.js/custom.js/app-theme.js/app-feedback.js) that live in
 * <head> and only ever EXECUTE once per session — their ONE registration
 * needs to keep firing on every redispatch, which is exactly what a plain
 * addEventListener listener does.
 *
 * But every PAGE-SPECIFIC inline <script> (the campaign wizard, every
 * edit form, every onboarding step, etc.) lives in <body> and — by
 * design, so each page keeps behaving like a fresh full load — gets
 * unconditionally re-executed by Turbo on EVERY visit to that page
 * (Turbo's PageRenderer.activateNewBodyScriptElements(), confirmed by
 * reading its source). Each re-execution calls addEventListener again,
 * registering ANOTHER listener — and since a listener registered on
 * `document` has nothing to do with the DOM nodes its ORIGINATING page
 * happened to touch, it is NEVER cleaned up just because that page was
 * later navigated away from and its body discarded. Over a session with
 * many navigations, this accumulates one extra copy of every page's setup
 * logic per visit — and app-turbo.js's redispatch fires ALL of them,
 * including every stale one from pages long gone, on every single future
 * navigation. That's a real, compounding bug (duplicate/triple/etc firing,
 * and stale closures reaching for DOM elements that no longer exist).
 *
 * ORIGINAL FIX (kept here as a documented dead end, live-confirmed
 * broken via real console errors — "document.getElementById(...) is
 * null" / "editLink is null" — thrown from page-specific scripts during
 * a Turbo redispatch): "any 'DOMContentLoaded' listener registered on
 * `document` AFTER the first DOMContentLoaded has already fired at
 * least once gets `{ once: true }` forced onto it; registrations
 * BEFORE that firing are the four global head scripts and should
 * persist." This reasoning has a real hole: it only accounts for
 * page-specific scripts being RE-EXECUTED by Turbo on a later
 * navigation (which does always happen after the first real
 * DOMContentLoaded, correctly) — it does NOT account for whichever
 * page the user happens to land on FIRST in a session. That page's OWN
 * body scripts execute during the browser's normal, one-time initial
 * parse of the document — which, by definition, happens BEFORE the
 * real DOMContentLoaded event fires (DOMContentLoaded doesn't fire
 * until parsing is complete) — meaning the FIRST page's own
 * page-specific scripts register their DOMContentLoaded listeners
 * before `hasFiredAtLeastOnce` ever becomes true, exactly like the
 * four true globals do, and incorrectly escape being once-patched.
 * Those NEVER-cleaned-up listeners then persist for the rest of the
 * session, firing (and throwing, once their originating page's
 * elements no longer exist) on every future navigation — confirmed
 * exactly this shape live: brand/campaigns's own inline script
 * (registering a listener that reads `#campaign-edit-link`) kept firing
 * and throwing on later navigations.
 *
 * REAL FIX: stop trying to infer "global vs. page-specific" from
 * TIMING (unreliable — as shown above, WHEN a script first runs
 * depends on which page happened to load first, not on what kind of
 * script it is) and check WHERE the calling code actually lives
 * instead, via the call stack. The four global scripts' own filenames
 * are baked into <script src="..."> tags and therefore always appear
 * in the stack trace of any function they define; a page's own inline
 * <script> block has no separate file — its stack frames show the
 * PAGE's own URL (e.g. "/brand/campaigns"), never one of these four
 * filenames. This is a straightforward substring check against
 * Error().stack, gated behind the same `type === 'DOMContentLoaded' &&
 * this === document` check as before so it never runs (and never pays
 * the mild cost of constructing a stack trace) for the vast majority
 * of addEventListener calls — click handlers, etc. — that aren't this
 * specific case at all.
 */
(function () {
    var GLOBAL_SCRIPT_FILENAMES = ['bootstrap.min.js', 'custom.js', 'app-theme.js', 'app-feedback.js', 'app-notifications.js'];

    function isRegisteredFromGlobalScript() {
        var stack = new Error().stack || '';
        return GLOBAL_SCRIPT_FILENAMES.some(function (filename) {
            return stack.indexOf(filename) !== -1;
        });
    }

    var originalAddEventListener = EventTarget.prototype.addEventListener;

    EventTarget.prototype.addEventListener = function (type, listener, options) {
        if (type === 'DOMContentLoaded' && this === document && !isRegisteredFromGlobalScript()) {
            if (options === undefined || options === false) {
                options = { once: true };
            } else if (options === true) {
                options = { capture: true, once: true };
            } else if (typeof options === 'object' && options !== null && !options.once) {
                options = Object.assign({}, options, { once: true });
            }
        }

        return originalAddEventListener.call(this, type, listener, options);
    };
})();
