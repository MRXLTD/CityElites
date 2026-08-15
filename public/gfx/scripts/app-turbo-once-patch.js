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
 * and stale closures reaching for DOM elements that no longer exist),
 * not just a performance nit — almost certainly the actual cause behind
 * "the campaign edit sheet doesn't open" and similar flakiness.
 *
 * The fix: any 'DOMContentLoaded' listener registered on `document` AFTER
 * the first DOMContentLoaded has already fired at least once gets
 * `{ once: true }` forced onto it automatically, transparently — no
 * change needed in any of the pages that register these (including
 * custom.js, which is off-limits to edit anyway). Registrations that
 * happen BEFORE the first firing (i.e. the four global head scripts,
 * executing during the very first page's initial parse) are left exactly
 * as authored, since those are the ones that legitimately need to keep
 * firing on every subsequent redispatch.
 *
 * This works because of a real ordering guarantee, not a heuristic: every
 * page-specific script can only ever be (re-)executed by Turbo as part of
 * a NAVIGATION, and a navigation — by definition — happens strictly after
 * the page's own initial load, i.e. strictly after the first
 * DOMContentLoaded has already fired. There is no scenario where a
 * page-specific script's addEventListener call happens before that first
 * firing, so this "before vs after" split correctly separates the two
 * categories every time, without needing to special-case custom.js by
 * name or inspect stack traces.
 */
(function () {
    let hasFiredAtLeastOnce = false;

    const originalAddEventListener = EventTarget.prototype.addEventListener;

    // Registered via the ORIGINAL, unpatched addEventListener, and first —
    // both matter less than they might seem here (the flag is only ever
    // read at future *registration* time, never at dispatch time, so this
    // listener's own position in the firing order for a given dispatch is
    // irrelevant) — but doing it this way keeps this self-contained and
    // avoids relying on the patched version behaving correctly on itself.
    originalAddEventListener.call(document, 'DOMContentLoaded', function () {
        hasFiredAtLeastOnce = true;
    });

    EventTarget.prototype.addEventListener = function (type, listener, options) {
        if (type === 'DOMContentLoaded' && this === document && hasFiredAtLeastOnce) {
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
