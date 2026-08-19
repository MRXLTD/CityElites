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

    /*
     * Splide (vendor's own auto-init inside custom.js, running as part
     * of the DOMContentLoaded redispatch just above — see brand/
     * campaigns/index.blade.php for where the .single-slider containers
     * this targets come from) measures its container's width once,
     * synchronously, at mount() — confirmed by reading
     * splide.min.js directly: its Layout module binds to `window`'s own
     * "resize load" events specifically to know when to re-measure later,
     * it never re-measures on its own otherwise. Reported live: cards in
     * the Inactive/Ended sliders render stretched full-width with no
     * "next card peek" after navigating away from Campaigns and back via
     * Turbo, but correctly sized after a real full-page reload — i.e.
     * exactly the shape of bug this "measured once, needs a nudge to
     * re-measure" mechanism produces, and the same one Leaflet already
     * has its own dedicated `window.addEventListener('resize', ...)`
     * fix for (influencer/discover.blade.php) for the analogous "the
     * container's real size wasn't settled yet when the library first
     * measured it" problem.
     *
     * A plain synthetic `resize` event is exactly what Splide's own
     * Layout module already listens for (confirmed above), so dispatching
     * one here forces it to re-measure against whatever the container's
     * ACTUAL current layout is, without needing any reference to the
     * Splide instance itself — custom.js (vendor, off-limits) is what
     * calls `new Splide(...)`, so there's no handle to call `.refresh()`
     * on directly from here. One rAF of delay (not synchronous,
     * matching this file's own established double-rAF pattern for the
     * fade-in class removal above) errs on the side of giving the
     * browser a real paint/layout pass to settle into before the
     * remeasure, in case the true cause turns out to be a timing issue
     * rather than a pure one-time-stale-measurement issue — cheap either
     * way, and harmless on pages with no Splide slider at all (the
     * event fires into the void, nothing listens).
     */
    requestAnimationFrame(function () {
        window.dispatchEvent(new Event('resize'));
    });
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
     * of iOS's segmented-control selection indicator.
     *
     * Launched on CLICK, not on page-load/render — the first version of
     * this waited for turbo:before-render (i.e. after the fade-out delay
     * and the actual body swap) and FLIP-animated the NEW page's own
     * circle from where the OLD one used to be. That's technically a
     * working slide, but the earliest it could possibly start was after
     * the whole navigation had already progressed — reported live as
     * feeling laggy/decoupled from the actual tap. This version instead
     * slides the circle that's ALREADY on screen, immediately, in
     * parallel with the fade-out and the network request Turbo is about
     * to make — the animation and the navigation now happen at the same
     * time instead of one after the other, so by the time the new page's
     * own (statically server-rendered, already-in-the-right-place)
     * circle appears, the slide has already visually landed.
     *
     * Deliberately does NOT reparent the <strong> into the clicked tab or
     * touch any .active-nav class — the whole page (including this
     * circle) is about to be destroyed by Turbo's own swap moments later
     * regardless, so there's nothing to keep "correct" beyond the next
     * couple hundred milliseconds. Just add a second translate() on top
     * of the circle's own resting transform (translate(-50%, -50%),
     * restated here since an inline style replaces the whole computed
     * transform rather than layering onto it) and let the permanent CSS
     * transition on .active-nav strong (app-theme.css) animate it — no
     * FLIP teleport-then-reset trick needed this time, since this is a
     * real forward transition from an already-at-rest starting point,
     * not a fake "where it used to be" starting point being faked after
     * the fact.
     */
    function slideActiveNavCircleToTab(tab) {
        const activeTab = document.querySelector('#footer-bar a.active-nav');
        const circle = activeTab ? activeTab.querySelector('strong') : null;

        // Nothing to animate FROM (current page's route matches no
        // footer tab) or already on this tab — either way, nothing to do.
        if (!circle || activeTab === tab) {
            return;
        }

        const oldRect = circle.getBoundingClientRect();
        const targetRect = tab.getBoundingClientRect();

        const deltaX = (targetRect.left + targetRect.width / 2) - (oldRect.left + oldRect.width / 2);
        const deltaY = (targetRect.top + targetRect.height / 2) - (oldRect.top + oldRect.height / 2);

        if (!deltaX && !deltaY) {
            return;
        }

        circle.style.transform = 'translate(-50%, -50%) translate(' + deltaX + 'px, ' + deltaY + 'px)';
    }

    if (!prefersReducedMotion) {
        document.addEventListener('click', function (event) {
            const tab = event.target.closest('#footer-bar a[href]:not([data-menu])');

            // href="#" placeholder tabs (About/Pricing/Chats/Applications
            // — features not built yet) and data-menu triggers (Menu,
            // the guest Log In/Sign Up sheets) never navigate anywhere,
            // so there's no real destination tab to slide toward.
            if (!tab || tab.getAttribute('href') === '#') {
                return;
            }

            slideActiveNavCircleToTab(tab);
        });
    }

    document.addEventListener('turbo:before-render', function (event) {
        event.detail.render = async function (currentElement, newElement) {
            removeStalePreloader(newElement);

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

    /*
     * ============================================================
     * NEVER CACHE A PAGE WITH AN ACTION SHEET LEFT OPEN
     * ============================================================
     * Turbo snapshots the current page right before navigating away
     * (turbo:before-cache) so it can flash that snapshot instantly if the
     * user revisits this exact page later, before the fresh fetch has
     * finished. If a `.menu` sheet was left `.menu-active` at that exact
     * moment (e.g. the user tapped a footer-bar tab or followed a link
     * inside a sheet without it ever getting a chance to close), that
     * open state gets baked into the cached snapshot and replays on the
     * NEXT visit to that page — reported live as a sheet's content
     * showing up mispositioned/"off screen" on pages that never even
     * triggered it, because it's a stale cached snapshot's leftover
     * state, not a fresh render. Closing every open sheet immediately
     * before Turbo takes that snapshot means a cached page can never
     * represent anything other than "nothing open."
     */
    document.addEventListener('turbo:before-cache', function () {
        document.querySelectorAll('.menu.menu-active').forEach(function (menu) {
            menu.classList.remove('menu-active');
        });

        document.querySelectorAll('.menu-hider.menu-active').forEach(function (hider) {
            hider.classList.remove('menu-active');
        });
    });
})();
