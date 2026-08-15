/*
 * Turbo Drive bridge — makes this app's existing, pre-Turbo scripts behave
 * correctly under persistent-shell navigation, and adds the fade
 * transition between screens. See the big comment in layouts/app.blade.php
 * next to the <script> tags for the full reasoning on WHY bootstrap.min.js/
 * custom.js/app-theme.js/app-feedback.js all moved to <head> — this file
 * is the other half of that mechanism.
 *
 * Loaded as a deferred <head> script, same as the others, so this itself
 * only ever runs once too (Turbo's head-deduplication — see that same
 * comment). No DOMContentLoaded wrapper needed here: registering listeners
 * on `document`/`window` doesn't need the DOM to be parsed first.
 */

/*
 * ============================================================
 * RE-RUN EXISTING PAGE-LOAD LOGIC AFTER EVERY TURBO NAVIGATION
 * ============================================================
 *
 * bootstrap.min.js/custom.js/app-theme.js/app-feedback.js all register
 * their real behavior inside `document.addEventListener('DOMContentLoaded',
 * ...)`. Since those scripts now live in <head> and only ever execute once
 * (per the mechanism above), that registration only ever happens once too
 * — so redispatching the DOMContentLoaded *event* here after every Turbo
 * visit safely re-invokes each of those already-registered callbacks
 * again, re-binding whatever they touch (OTP inputs, the ajax-registration
 * form, vendor's own [data-menu]/[data-toggle-theme]/[data-menu-load]/etc.
 * per-element click wiring, this app's MutationObservers) against the
 * fresh body Turbo just swapped in — without ever registering a SECOND
 * copy of any of those listeners, since the registration code itself
 * doesn't re-run.
 */
/*
 * turbo:load fires once for the page's own initial load too, not just
 * subsequent Turbo-driven navigations — and on that very first load, the
 * real browser DOMContentLoaded has already fired and already ran every
 * script's setup correctly on its own, before Turbo even finishes
 * initializing. Redispatching again in response to THAT first turbo:load
 * would immediately double-run every one of those setup routines back to
 * back, on every single page view — exactly the duplicate-listener problem
 * this file exists to prevent, just moved to happen a moment earlier. This
 * script only runs once ever (head-dedup), so a plain closured flag is
 * enough to skip exactly that first, redundant firing and nothing else.
 */
let hasHandledFirstLoad = false;

document.addEventListener('turbo:load', function () {

    if (!hasHandledFirstLoad) {
        hasHandledFirstLoad = true;
        return;
    }

    /*
     * One specific element survives every Turbo body-swap even though
     * everything else inside <body> gets discarded: custom.js creates
     * .menu-hider via `document.body.insertAdjacentElement('beforebegin',
     * ...)` — "beforebegin" relative to <body> inserts it as a SIBLING of
     * <body> (a child of <html>), not inside body at all, so Turbo's
     * `document.body.replaceWith(newElement)` never touches it. custom.js
     * itself only creates a new one if none exists yet, so that part is
     * already safe to re-run — but if it also attaches its own click
     * listener directly to that surviving node (rather than relying on
     * delegation), redispatching DOMContentLoaded below would stack a
     * duplicate listener onto the SAME node every single navigation,
     * compounding forever. Removing it here first forces custom.js's own
     * "create if missing" check to make a genuinely fresh, listener-free
     * one on every visit, closing that off without needing to touch
     * custom.js itself.
     */
    document.querySelectorAll('.menu-hider').forEach(function (el) { el.remove(); });

    document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true, cancelable: true }));
});

/*
 * ============================================================
 * FADE TRANSITION BETWEEN SCREENS
 * ============================================================
 *
 * Turbo's documented mechanism for custom page transitions: a
 * `turbo:before-render` listener can replace `event.detail.render` with
 * its own (currentElement, newElement) => {...} function, which Turbo
 * then calls instead of its default `document.body.replaceWith(newElement)`
 * — confirmed by reading PageView#allowsImmediateRender in Turbo's own
 * source (it reads event.detail.render and assigns it onto the renderer
 * used for the actual swap), not assumed from docs alone.
 */
(function () {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /*
     * Exactly one .page-content per page, unambiguous — deliberately not
     * also matching .page-title (some pages nest their own .page-title
     * INSIDE .page-content, others — only the three home/*.blade.php
     * views, via @section('page_title') — render it as a separate sibling
     * BEFORE .page-content; querying both meant `elements[0]` in
     * waitForFadeOut below was whichever one happened to win that
     * ambiguity, page-type-dependent). #footer-bar and the sidebar sheets
     * are outside .page-content entirely, so they're never touched by the
     * opacity transition: they still get replaced along with the rest of
     * the body (see the big <head> comment for why they aren't
     * data-turbo-permanent instead), but an instant, synchronous swap of
     * visually-identical markup with no opacity animation on it produces
     * no visible flash of its own. Reported live as the bottom nav
     * visibly "disappearing and reappearing" when the fade was body-wide.
     */
    function fadeTarget(root) {
        return root.querySelector('.page-content');
    }

    function waitForFadeOut(element) {
        if (!element) {
            return Promise.resolve();
        }

        return new Promise(function (resolve) {
            let done = false;

            function finish() {
                if (done) { return; }
                done = true;
                element.removeEventListener('transitionend', finish);
                resolve();
            }

            element.addEventListener('transitionend', finish);
            // Safety net: some renders (e.g. the very first, or a visit that
            // never actually changes anything visible) can fail to fire
            // transitionend at all — never block navigation indefinitely.
            setTimeout(finish, 200);

            element.classList.add('turbo-fade-out');
        });
    }

    /*
     * #preloader (the full-screen fixed spinner shown while the very
     * first page load's assets/theme are still settling) is hidden by
     * custom.js via a bare `setTimeout(..., 150)` that sits OUTSIDE any
     * DOMContentLoaded wrapper, at the top of the file — it runs exactly
     * once, the moment custom.js's own <script> tag first executes. Now
     * that custom.js lives in <head> and only ever executes once (see
     * layouts/app.blade.php), that one-shot timer only ever fires for the
     * real first load too. Every page's markup includes a fresh
     * #preloader div unconditionally (layouts/app.blade.php has no way to
     * know client-side whether this is a first load or a Turbo visit), so
     * every subsequent Turbo-swapped-in body arrives with its OWN new
     * #preloader — full-screen, z-index 99999, no .preloader-hide class —
     * and nothing left to ever hide THAT one, since custom.js won't
     * re-run to do it again. Stripped from newElement here, before it's
     * ever inserted into the document, so it's never visible for even a
     * frame on a Turbo-driven navigation.
     */
    function removeStalePreloader(newElement) {
        newElement.querySelectorAll('#preloader').forEach(function (el) { el.remove(); });
    }

    /*
     * Sliding footer-bar active-tab highlight (".active-nav strong", the
     * accent-coloured circle behind the active tab's icon) — a "Liquid
     * Glass" style slide from the old tab to the new one, in the spirit
     * of iOS's segmented-control selection indicator. #footer-bar isn't a
     * persistent DOM node across navigations (see fadeTarget's comment
     * above for why), so there's no single continuously-existing circle
     * element to animate — this uses the FLIP technique instead: measure
     * the OLD circle's position before the swap, then — once the NEW
     * circle exists in the live document — instantly place it (via an
     * un-transitioned transform) at that old position, then let the CSS
     * transition on .active-nav strong (app-theme.css) animate it back to
     * its natural resting position. Silently does nothing if either tab
     * has no active circle (e.g. a page whose route matches no footer
     * tab) or the position didn't actually change (same tab active
     * before and after — e.g. navigating between two campaign sub-pages,
     * both under the Campaigns tab).
     */
    function findActiveNavCircle(root) {
        return root.querySelector('#footer-bar .active-nav strong');
    }

    function captureActiveNavRect(currentElement) {
        const circle = findActiveNavCircle(currentElement);
        return circle ? circle.getBoundingClientRect() : null;
    }

    function flipActiveNavCircle(newElement, previousRect) {
        if (!previousRect) {
            return;
        }

        const circle = findActiveNavCircle(newElement);

        if (!circle) {
            return;
        }

        const newRect = circle.getBoundingClientRect();
        const deltaX = previousRect.left - newRect.left;
        const deltaY = previousRect.top - newRect.top;

        if (!deltaX && !deltaY) {
            return;
        }

        // The base CSS transform (translate(-50%, -50%)) centers this
        // circle within its own tab — has to be restated here since an
        // inline style completely replaces the computed transform, not
        // layer on top of it.
        circle.style.transition = 'none';
        circle.style.transform = 'translate(-50%, -50%) translate(' + deltaX + 'px, ' + deltaY + 'px)';

        // Forces layout, so the browser actually registers the position
        // above as a real starting point before the next frame animates
        // away from it — without this, both style writes can get
        // coalesced into a single repaint and the circle just appears at
        // its resting position with no visible slide at all.
        circle.getBoundingClientRect();

        requestAnimationFrame(function () {
            circle.style.transition = '';
            circle.style.transform = '';
        });
    }

    document.addEventListener('turbo:before-render', function (event) {
        event.detail.render = async function (currentElement, newElement) {
            removeStalePreloader(newElement);

            const previousNavRect = prefersReducedMotion ? null : captureActiveNavRect(currentElement);

            if (prefersReducedMotion) {
                currentElement.replaceWith(newElement);
                return;
            }

            await waitForFadeOut(fadeTarget(currentElement));

            const incomingTarget = fadeTarget(newElement);

            if (incomingTarget) {
                incomingTarget.classList.add('turbo-fade-in');
            }

            currentElement.replaceWith(newElement);

            flipActiveNavCircle(newElement, previousNavRect);

            // Two rAFs: the first lets the browser register the freshly-
            // inserted element's starting (faded-out) state before the
            // class removal below is what actually triggers the CSS
            // transition to opacity:1 — removing it in the very same frame
            // it was added can get coalesced into a no-op with no visible
            // transition at all.
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    if (incomingTarget) {
                        incomingTarget.classList.remove('turbo-fade-in');
                    }
                });
            });
        };
    });
})();
