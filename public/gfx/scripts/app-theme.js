document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const modeStorageKey = 'InfluencerApp-Theme';
    const accentStorageKey = 'InfluencerApp-Accent';
    const isAuthenticated = body.hasAttribute('data-authenticated');

    /*
     * Root cause of the long-running ".menu-hider intercepts/paints over
     * a sheet's own content" saga (blur/dim that should stay confined to
     * the backdrop behind an open sheet instead swallowing clicks meant
     * for the sheet, or — reported live — visually covering the sheet
     * itself): vendor's custom.js (off-limits to edit) creates .menu-hider
     * via `document.body.insertAdjacentElement('beforebegin', div)`,
     * which makes it a SIBLING of <body> (a child of <html>, positioned
     * before it) — not a descendant of <body> at all. Every .menu sheet,
     * by contrast, lives deep inside <body> > #page. Per the CSS stacking
     * spec this shouldn't matter (neither <body> nor #page establishes
     * its own stacking context, so both elements' z-index should still
     * compare directly in the root context) — but every previous attempt
     * at fixing this was CSS-only (opacity, blur, z-index gaps, GPU-layer
     * promotion) and none reliably worked, including forcing z-index via
     * devtools inline style having zero visible effect, which only makes
     * sense if the browser's actual paint/hit-test order isn't being
     * decided by the CSS cascade at all. An element sitting outside
     * <body> entirely is a genuinely unusual DOM shape that real-world
     * browser engines are unlikely to have battle-tested for compositing
     * correctness — this is the one thing about this bug that's
     * structural rather than a style value, and hasn't been tried yet.
     *
     * Fix: move it into #page, as the first child — the same immediate
     * parent every .menu sheet already shares — the moment it's safe to
     * (this callback runs right after custom.js's own DOMContentLoaded
     * listener, since same-event listener registration order determines
     * firing order, and this script's <script> tag comes after custom.js's
     * in layouts/app.blade.php, so .menu-hider is guaranteed to already
     * exist here). Turbo Drive is active in this app (see CLAUDE.md's
     * "Turbo Drive" standing gotchas) and this whole callback re-runs on
     * every Turbo navigation via app-turbo.js's synthetic DOMContentLoaded
     * redispatch — the parentElement check is what keeps THIS specific
     * step a no-op on every run after the first, not a one-time-only
     * guarantee.
     */
    const menuHider = document.querySelector('.menu-hider');
    const pageEl = document.getElementById('page');

    if (menuHider && pageEl && menuHider.parentElement !== pageEl) {
        pageEl.insertBefore(menuHider, pageEl.firstChild);
    }

    /*
     * Root cause of "appearance preference not respected, always ends up
     * dark": vendor's own custom.js (off-limits to edit — see CLAUDE.md)
     * ships a second, entirely independent dark/light mechanism keyed off
     * its own localStorage entry, "Appkit-Theme" — never written or read
     * by anything of ours. Its click handlers on [data-toggle-theme]
     * never actually fire (our own delegated capture-phase listener further
     * down calls stopImmediatePropagation() before the event reaches them),
     * but its page-load check isn't click-gated: roughly 500ms after every
     * page's sidebar data-menu-load AJAX finishes, it unconditionally
     * re-reads localStorage['Appkit-Theme'] and, if that key is set to
     * 'dark-mode'/'light-mode' (which it can be — vendor's own code writes
     * it the moment it ever finds body still at its unresolved
     * 'detect-theme' class, e.g. the first time this ran before this
     * script existed), forces document.body.className to match, silently
     * stomping this app's real, server-persisted theme_mode preference
     * ~500ms into every page view, well after the correct theme already
     * painted. Since vendor's script itself can't be edited, the key is
     * scrubbed here instead, before vendor's delayed check ever reads it —
     * with nothing our own click handling or system-preference resolution
     * below ever writing to it again, it stays permanently harmless.
     */
    localStorage.removeItem('Appkit-Theme');

    /*
     * Appearance ("mode") is auto/light/dark and is what gets saved.
     * The visible body class is always the *resolved* light/dark, since
     * 'auto' has no CSS of its own — it just means "track the system".
     *
     * window.__appTheme/window.__appThemeGlobalsInitialized below are
     * genuinely load-bearing, not vestigial: Turbo Drive is active in this
     * app, and app-turbo.js redispatches a synthetic DOMContentLoaded on
     * every navigation specifically so this callback (and every other
     * global script's) re-runs against the fresh body. Without this guard,
     * the 3s footer-icon poll setInterval, both MutationObservers, and
     * every delegated click listener registered further down would
     * re-register once per navigation, compounding for the rest of the
     * session — exactly the class of bug CLAUDE.md's Turbo Drive gotchas
     * warn about. Do not remove this guard.
     */
    let currentMode = body.getAttribute('data-theme-mode')
        || localStorage.getItem(modeStorageKey)
        || 'auto';

    function getSystemTheme() {
        return window.matchMedia('(prefers-color-scheme: dark)').matches
            ? 'dark'
            : 'light';
    }

    function resolveTheme(mode) {
        return mode === 'auto' ? getSystemTheme() : mode;
    }

    function updatePickerActiveStates() {
        document.querySelectorAll('[data-set-theme-mode]').forEach(function (el) {
            el.classList.toggle('active', el.dataset.setThemeMode === currentMode);
        });

        document.querySelectorAll('[data-set-accent]').forEach(function (el) {
            el.classList.toggle('active', el.dataset.setAccent === document.body.getAttribute('data-accent'));
        });
    }

    function applyResolvedTheme(resolved) {
        const currentBody = document.body;

        currentBody.classList.remove('theme-light', 'theme-dark', 'detect-theme');
        currentBody.classList.add('theme-' + resolved);

        /*
         * Queried fresh every call rather than cached once at
         * DOMContentLoaded — cheap enough, and avoids ever needing to
         * re-derive this list if a future menu adds another
         * [data-toggle-theme] switch. (The sidebar's own Dark Mode
         * switch, in menu-main.blade.php, used to only exist after a
         * later data-menu-load AJAX fetch when this comment was
         * written — that menu is now rendered directly server-side, see
         * layouts/app.blade.php, so it's present from the start too.)
         *
         * Deferred one frame (2026-08-25): setting `.checked` in the SAME
         * synchronous tick as the body class swap above meant the browser
         * had to reconcile the checkbox's own `:checked`-driven transition
         * (transform/background-color on its ::before/::after — see
         * app-theme.css) at the exact same moment as the theme-wide
         * class change, which cascades through effectively every element
         * on the page. Reported live: the app-settings.blade.php Sound
         * Notifications switch (a plain, isolated checkbox with nothing
         * else changing alongside it) animated correctly once app-theme.
         * css's own transition-list bug was fixed, but THIS switch still
         * snapped instantly even after that same fix — the one concrete
         * difference between the two is this bundled body-class change.
         * requestAnimationFrame lets the browser commit the body-class-
         * driven style recalculation as its own paint step first, so the
         * checkbox's `:checked` change lands in a later, isolated frame
         * with a real "before" state to transition from, matching how
         * the already-working Notifications switch naturally behaves.
         */
        requestAnimationFrame(function () {
            document.querySelectorAll('input[type="checkbox"][data-toggle-theme]').forEach(function (control) {
                control.checked = resolved === 'dark';
            });
        });
    }

    function syncPreferencesToServer() {
        if (!isAuthenticated) {
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]');

        if (!csrfToken) {
            return;
        }

        fetch('/preferences/theme', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken.content,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                theme_mode: currentMode,
                accent_color: document.body.getAttribute('data-accent'),
            }),
        }).catch(function () {
            /* Best-effort sync — the choice still applies locally either way. */
        });
    }

    function setMode(mode) {
        currentMode = mode;
        localStorage.setItem(modeStorageKey, mode);
        applyResolvedTheme(resolveTheme(mode));
        updatePickerActiveStates();
        syncPreferencesToServer();
    }

    function setAccent(accent) {
        document.body.setAttribute('data-accent', accent);
        localStorage.setItem(accentStorageKey, accent);
        updatePickerActiveStates();
        syncPreferencesToServer();
    }

    /*
     * Initial paint. Authenticated users already have the correct
     * data-theme-mode/data-accent rendered server-side from their saved
     * account preference (layouts/app.blade.php) — for an explicit
     * light/dark mode the body class is already right too, we just need
     * to resolve 'auto'. Guests fall back to localStorage, then system
     * preference.
     */
    if (!isAuthenticated) {
        const storedAccent = localStorage.getItem(accentStorageKey);

        if (storedAccent) {
            body.setAttribute('data-accent', storedAccent);
        }
    }

    applyResolvedTheme(resolveTheme(currentMode));
    updatePickerActiveStates();

    /*
     * app-theme.css only animates colour changes on body.theme-transitions-
     * ready — .detect-theme has no styling of its own, so the very first
     * resolution above (e.g. system-preference/auto users going from
     * "unstyled" to their real theme) would otherwise visibly fade in
     * instead of just appearing, on every single page load. Arm
     * transitions only after that first paint has already happened, so
     * they still animate every *later* change (toggle clicks, etc.).
     */
    requestAnimationFrame(function () {
        requestAnimationFrame(function () {
            document.body.classList.add('theme-transitions-ready');
        });
    });

    /*
     * ============================================================
     * PAGE-TITLE SCROLL FADE (app-wide)
     * ============================================================
     *
     * Every page's own .page-title-fixed bar ("Campaigns", "Dashboard",
     * etc — see .page-title-fixed in app-theme.css/bootstrap.css, a
     * position:fixed bar with no explicit `top`, same "static position"
     * mechanic as Discovery's own fixed map) now fades out on scroll
     * down and back in on scroll up — the identical scroll-linked-
     * opacity technique already proven on that map (influencer/
     * discover.blade.php's updateMapFade()): a pure function of the
     * CURRENT scroll position, no CSS transition (which would visibly
     * lag a scroll-linked effect instead of tracking it 1:1 with the
     * finger), fading fully over exactly the bar's own height.
     *
     * Built here instead of duplicated per page, since every page with
     * a title bar wants identical behavior. Queries .page-title-fixed
     * fresh from the DOM on every call rather than caching an element
     * reference or its height, since Turbo replaces <body> — and
     * therefore this element — wholesale on every navigation; a page
     * with no title bar at all (e.g. Discovery, which removed its own
     * per explicit request — see CLAUDE.md) is a harmless no-op here.
     */
    function updatePageTitleFade() {
        const titleEl = document.querySelector('.page-title-fixed');

        // A pinned title (the chat thread header) never fades — see
        // .page-title-pinned in app-theme.css.
        if (!titleEl || titleEl.classList.contains('page-title-pinned')) {
            return;
        }

        const fadeHeight = titleEl.offsetHeight || 1;
        const progress = Math.min(1, Math.max(0, window.scrollY / fadeHeight));

        titleEl.style.opacity = String(1 - progress);
    }

    /*
     * Run on every DOMContentLoaded firing (a real page load AND every
     * Turbo redispatch) so a page landed on already scrolled — e.g.
     * Turbo restoring scroll position on back-navigation — shows the
     * correct fade immediately instead of waiting for the next scroll
     * event.
     */
    updatePageTitleFade();

    /*
     * Always repointed at THIS run's fresh implementations — see the big
     * comment above currentMode's declaration for why this exists at all.
     */
    window.__appTheme = {
        setMode: setMode,
        setAccent: setAccent,
        resolveTheme: resolveTheme,
        getCurrentMode: function () { return currentMode; },
        updatePickerActiveStates: updatePickerActiveStates,
    };

    /*
     * ============================================================
     * ONE-TIME GLOBAL SETUP
     * ============================================================
     *
     * Everything in this block registers a listener meant to exist
     * exactly once for the whole session — on `document`, on the
     * prefers-color-scheme MediaQueryList, or (for the MutationObservers)
     * on document.documentElement. Turbo Drive is active in this app and
     * this whole callback re-runs on every navigation (see the comment
     * above currentMode's declaration) — the __appThemeGlobalsInitialized
     * guard is what stops every listener below from being registered
     * again, and again, once per navigation, for the rest of the session.
     * Do not remove.
     */
    if (!window.__appThemeGlobalsInitialized) {
        window.__appThemeGlobalsInitialized = true;

        document.addEventListener('click', function (event) {
            const modeControl = event.target.closest('[data-set-theme-mode]');

            if (modeControl) {
                event.preventDefault();
                window.__appTheme.setMode(modeControl.dataset.setThemeMode);
                return;
            }

            const accentControl = event.target.closest('[data-set-accent]');

            if (accentControl) {
                event.preventDefault();
                window.__appTheme.setAccent(accentControl.dataset.setAccent);
                return;
            }

            const toggleControl = event.target.closest('[data-toggle-theme]');

            if (!toggleControl) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            const current = window.__appTheme.getCurrentMode();
            const nextMode = window.__appTheme.resolveTheme(current) === 'dark' ? 'light' : 'dark';

            window.__appTheme.setMode(nextMode);
        }, true);

        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

        const systemThemeChanged = function (event) {
            if (window.__appTheme.getCurrentMode() === 'auto') {
                applyResolvedTheme(event.matches ? 'dark' : 'light');
            }
        };

        if (mediaQuery.addEventListener) {
            mediaQuery.addEventListener('change', systemThemeChanged);
        } else {
            mediaQuery.addListener(systemThemeChanged);
        }

        /*
         * Catches the moment menu-main.blade.php's Dark Mode switch, or
         * menu-colors.blade.php's Auto/Light/Dark + accent swatch picker,
         * is actually added to the page (both are AJAX-injected on first
         * menu open, via data-menu-load) so they show the correct current
         * state immediately — even if the user opens the menu without
         * having triggered applyResolvedTheme() again since page load.
         * Without this, updatePickerActiveStates()'s own querySelectorAll
         * finds nothing on the initial call (these elements don't exist
         * in the DOM yet at that point), and nothing ever re-runs it once
         * they do exist — reported live as the Theme sheet never showing
         * the actual saved mode/accent as selected on reopen.
         */
        const themeSwitchObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (!(node instanceof HTMLElement)) {
                        return;
                    }

                    const inputs = node.matches('input[type="checkbox"][data-toggle-theme]')
                        ? [node]
                        : Array.from(node.querySelectorAll('input[type="checkbox"][data-toggle-theme]'));

                    inputs.forEach(function (input) {
                        input.checked = window.__appTheme.resolveTheme(window.__appTheme.getCurrentMode()) === 'dark';
                    });

                    const hasPicker = node.matches('[data-set-theme-mode], [data-set-accent]')
                        || node.querySelector('[data-set-theme-mode], [data-set-accent]');

                    if (hasPicker) {
                        window.__appTheme.updatePickerActiveStates();
                    }
                });
            });
        });

        themeSwitchObserver.observe(document.documentElement, { childList: true, subtree: true });

        /*
         * Locks the underlying page's scroll for as long as any .menu sheet
         * is open — previously, a sheet whose content fit within its own
         * height (nothing to scroll internally) let scroll gestures over it
         * "leak through" to the page behind it, visibly scrolling the
         * background while a modal sheet was supposed to be blocking
         * interaction with it entirely. position:fixed (not just
         * overflow:hidden) is needed for iOS Safari specifically, which
         * doesn't reliably respect overflow:hidden on body for blocking
         * touch-drag scrolling — scrollY is captured/restored around it so
         * the page doesn't visibly jump to the top while locked.
         *
         * Driven by a MutationObserver on .menu-hider's own class attribute
         * rather than wiring into every individual place that toggles
         * .menu-active (data-menu clicks, close-menu, backdrop taps, this
         * app's own custom per-sheet JS) — .menu-hider already gets
         * .menu-active added/removed by all of those uniformly, so this
         * catches every one of them from a single, sheet-agnostic place.
         * document.body.style.* below reads document.body FRESH every
         * call rather than a cached reference — harmless carryover from
         * this app's since-removed Turbo Drive days (where body itself
         * got replaced on every navigation), doesn't hurt anything now.
         *
         * lockBodyScroll()/unlockBodyScroll() are BOTH guarded to be
         * no-ops unless the logical locked/unlocked state is actually
         * changing — this is load-bearing, not defensive extra caution.
         * Root cause of a real, reported, cross-browser bug (blur/scroll/
         * stacked-sheets on reopening ANY sheet, and separately "Edit
         * Campaign does nothing" — both traced to this): every
         * openMenu()-style transition (this app's own JS, AND vendor's
         * own [data-menu] handler in custom.js) does
         * `document.querySelectorAll('.menu-active').forEach(remove)`
         * THEN re-adds `.menu-active` to the new target AND to
         * .menu-hider — meaning .menu-hider's class attribute gets a
         * REMOVE mutation immediately followed by an ADD mutation, even
         * when transitioning directly from one open sheet to another
         * (.menu-hider was never really "closed" in between). Confirmed
         * live with a synthetic MutationObserver test tracing exactly
         * this sequence: the observer callback fires once per mutation
         * record, and — since MutationObserver callbacks run in a
         * microtask AFTER both synchronous mutations have already
         * happened — EVERY record it receives sees the SAME final,
         * already-settled classList, not the state at the time of that
         * specific mutation. So both the remove record AND the add
         * record see ".menu-active present" and both called
         * lockBodyScroll() — twice (sometimes three times, depending on
         * how many mutation records the browser batches) for a single
         * logical "still open, just switched sheets" transition. Each
         * extra call re-reads window.scrollY while the page is ALREADY
         * pinned by the previous call's own position:fixed, which
         * reports a bogus value (typically 0, since a position:fixed
         * body has nothing left to scroll) and overwrites the real
         * lockedScrollY with it — corrupting the value unlockBodyScroll()
         * later restores the page to, and, depending on exactly how the
         * browser resolves the intermediate position:fixed re-applications
         * mid-transition, can leave the page unlocked/scrollable while a
         * sheet is still supposed to be shown. This is a pure JS/DOM-
         * state bug, not a rendering or compositing one — consistent
         * with it reproducing identically on Firefox, Chrome, and Safari
         * alike, which ruled out every earlier compositing-layer theory
         * this bug was previously chased under.
         */
        let lockedScrollY = 0;
        let isBodyScrollLocked = false;

        function lockBodyScroll() {
            if (isBodyScrollLocked) {
                return;
            }

            isBodyScrollLocked = true;
            lockedScrollY = window.scrollY;
            document.body.style.position = 'fixed';
            document.body.style.top = '-' + lockedScrollY + 'px';
            document.body.style.left = '0';
            document.body.style.right = '0';
        }

        function unlockBodyScroll() {
            if (!isBodyScrollLocked) {
                return;
            }

            isBodyScrollLocked = false;
            document.body.style.position = '';
            document.body.style.top = '';
            document.body.style.left = '';
            document.body.style.right = '';
            window.scrollTo(0, lockedScrollY);
        }

        const menuHiderScrollLockObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                const target = mutation.target;

                if (!(target instanceof HTMLElement) || !target.classList.contains('menu-hider')) {
                    return;
                }

                if (target.classList.contains('menu-active')) {
                    lockBodyScroll();
                } else {
                    unlockBodyScroll();
                }
            });
        });

        menuHiderScrollLockObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'], subtree: true });

        /*
         * ============================================================
         * OTP SHEET: BLOCK DISMISSAL
         * ============================================================
         *
         * #menu-otp (components/otp-verification.blade.php) must stay open
         * until the user actually verifies — this app's own middleware
         * (EnsureEmailVerified) already stops an unverified user from
         * reaching any other page server-side, but the sheet itself is
         * still a normal AppKit [data-menu] sheet, and vendor's own
         * custom.js unconditionally wires `.close-menu`/`.menu-hider`
         * clicks to remove `.menu-active` from every open sheet (see
         * custom.js — not editable, off-limits per project convention).
         * A capture-phase document listener runs before that bubble-phase
         * element listener in the DOM event flow, so stopping propagation
         * here keeps vendor's handler from ever seeing the click at all
         * while #menu-otp is the one open. otp-verification.blade.php
         * also ships with no .close-menu icon of its own — this is the
         * backstop for the backdrop (.menu-hider) tap, which still exists
         * for every other sheet.
         */
        document.addEventListener('click', function (event) {
            const otpMenu = document.getElementById('menu-otp');

            if (!otpMenu || !otpMenu.classList.contains('menu-active')) {
                return;
            }

            if (event.target.closest('.close-menu, .menu-hider')) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);

        /*
         * ============================================================
         * CHECKBOX / RADIO ROW CLICK DELEGATION
         * ============================================================
         *
         * AppKit's icon-check pattern renders the visible checkmark as
         * separate <i> icon elements next to (not inside) the <label>, so
         * clicking the label text or the icons doesn't reliably toggle the
         * underlying input via the native label[for] association.
         *
         * This delegates clicks anywhere inside a .form-check row to the
         * row's checkbox/radio input, so the whole row is clickable. Uses
         * a single document-level listener so it also covers rows created
         * dynamically after page load (e.g. the social "More than 1M"
         * checkbox), without needing to be wired up per-page.
         */
        document.addEventListener('click', function (event) {

            const row = event.target.closest('.form-check');

            if (!row) {
                return;
            }

            const input = row.querySelector('input[type="checkbox"], input[type="radio"]');

            if (!input || input.disabled || event.target === input) {
                return;
            }

            event.preventDefault();

            if (input.type === 'radio') {
                if (input.checked) {
                    return;
                }

                input.checked = true;
            } else {
                input.checked = !input.checked;
            }

            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        /*
         * ============================================================
         * RESET APPEARANCE ON LOGOUT
         * ============================================================
         *
         * Explicit product decision: logging out resets the ACCENT colour
         * back to the app default (blue) for whoever browses as a guest
         * next on this device, but deliberately leaves the dark/light
         * MODE alone — localStorage['InfluencerApp-Theme'] keeps
         * whatever this user last had, so the page doesn't visibly flip
         * light/dark right at the moment of logging out, and a genuinely
         * fresh guest (nothing ever stored) still correctly falls through
         * to the system preference, same as always (see currentMode's own
         * fallback chain above) — nothing about that needs to change here.
         * Logging back in already correctly restores this exact user's
         * own saved theme_mode/accent_color from the database regardless
         * of whatever's sitting in localStorage (see the isAuthenticated
         * branch above — localStorage is only ever consulted for guests).
         *
         * The logout link (menu-main.blade.php) is a real <a> whose
         * onclick calls the containing form's plain .submit() — which,
         * unlike requestSubmit(), does NOT dispatch a 'submit' event, so
         * a 'submit' listener here would never fire. Delegated click
         * listener instead, matching the pattern used everywhere else in
         * this file; doesn't need to preventDefault or coordinate with
         * the existing onclick in any way, just needs to run before the
         * browser actually navigates away, which any synchronous work
         * here already guarantees.
         */
        document.addEventListener('click', function (event) {
            if (event.target.closest('#logout-link')) {
                localStorage.setItem(accentStorageKey, 'blue');
            }
        });

        /*
         * The one-time scroll listener backing PAGE-TITLE SCROLL FADE
         * above — registered exactly once (a window-level scroll
         * listener re-registered on every Turbo redispatch would
         * accumulate a fresh duplicate per navigation, the same
         * accumulation risk documented throughout this guarded block).
         * Calls updatePageTitleFade(), which captures no page-specific
         * closure state of its own (only ever reads document/window
         * fresh at call time) — safe to keep calling the version
         * defined on this first run for the rest of the session, same
         * as every other listener in this block.
         */
        let pageTitleFadeTicking = false;

        window.addEventListener('scroll', function () {
            if (!pageTitleFadeTicking) {
                pageTitleFadeTicking = true;
                window.requestAnimationFrame(function () {
                    pageTitleFadeTicking = false;
                    updatePageTitleFade();
                });
            }
        }, { passive: true });

        /*
         * ============================================================
         * GLOBAL UNREAD-MESSAGE + NOTIFICATION POLLING
         * ============================================================
         *
         * Drives the footer-bar Chats tab's mail-outline /
         * mail-unread-outline icon (layouts/app.blade.php) AND the
         * notification banner/chime feature (app-notifications.js) off
         * the SAME poll/interval — NotificationController::poll() folds
         * both concerns into one response rather than running two
         * separate setIntervals, per explicit steer ("we're already
         * polling to know when to update the bottom menu icon"). Same
         * "poll every few seconds while the tab is visible" convention
         * chat/show.blade.php's own open-conversation poller already
         * uses, just app-wide instead of scoped to one conversation
         * screen. Registered exactly once, same accumulation risk as
         * every other listener in this block — a setInterval
         * re-registered on every Turbo redispatch would stack a fresh
         * duplicate poller per navigation.
         *
         * #footer-chats-icon is queried fresh both before AND after the
         * fetch (not cached) — Turbo replaces it wholesale on every
         * navigation, and a navigation could easily happen while a
         * request is still in flight. A guest page (or any page with no
         * footer Chats tab) simply has no such element, so this is a
         * harmless no-op for guests without needing its own separate
         * auth check.
         *
         * sinceCursor is seeded from the server's own clock
         * (layouts/app.blade.php renders it onto <body>) and updated
         * from every poll response's own server_time — never the
         * browser's clock, same clock-skew avoidance chat/show.blade.php's
         * own poll cursor already established.
         */
        let notificationsSinceCursor = document.body.dataset.notificationsSince || null;

        setInterval(function () {
            if (document.hidden || !document.getElementById('footer-chats-icon')) {
                return;
            }

            const url = notificationsSinceCursor
                ? '/notifications/poll?since=' + encodeURIComponent(notificationsSinceCursor)
                : '/notifications/poll';

            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (data) {
                    if (!data) {
                        return;
                    }

                    const icon = document.getElementById('footer-chats-icon');

                    if (icon) {
                        icon.setAttribute('name', data.unread_messages ? 'mail-unread-outline' : 'mail-outline');
                    }

                    if (data.server_time) {
                        notificationsSinceCursor = data.server_time;
                    }

                    if (window.AppNotifications) {
                        window.AppNotifications.handlePoll(data);
                    }
                })
                .catch(function () { /* best-effort — a missed poll just retries next interval */ });
        }, 3000);

    }

    /*
     * ============================================================
     * OTP VERIFICATION
     * ============================================================
     */

    function setupOtpInputs() {
        const inputs = Array.from(
            document.querySelectorAll('#menu-otp .otp')
        );

        const hiddenCode = document.getElementById('otp-code');

        const otpForm = document.querySelector(
            '#menu-otp form[action*="verification/verify"]'
        );

        if (!inputs.length || !hiddenCode || !otpForm) {
            return;
        }

        function updateCode() {
            hiddenCode.value = inputs
                .map(function (input) {
                    return input.value.replace(/\D/g, '');
                })
                .join('');
        }

        function submitOtp() {
            updateCode();

            if (hiddenCode.value.length !== inputs.length) {
                return;
            }

            const submitButton = otpForm.querySelector(
                'button[type="submit"]'
            );

            /*
             * requestSubmit() actually triggers the normal form
             * submission/validation process.
             */
            if (typeof otpForm.requestSubmit === 'function') {
                if (submitButton) {
                    submitButton.disabled = true;
                }

                otpForm.requestSubmit(submitButton);
                return;
            }

            /*
             * Fallback for older browsers.
             */
            otpForm.submit();
        }

        inputs.forEach(function (input, index) {

            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('maxlength', '1');

            if (index === 0) {
                input.setAttribute('autocomplete', 'one-time-code');
            } else {
                input.setAttribute('autocomplete', 'off');
            }

            input.addEventListener('input', function () {

                this.value = this.value
                    .replace(/\D/g, '')
                    .slice(0, 1);

                updateCode();

                if (this.value && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                    inputs[index + 1].select();
                    return;
                }

                /*
                 * Fourth digit entered:
                 * submit the real form.
                 */
                if (
                    index === inputs.length - 1 &&
                    hiddenCode.value.length === inputs.length
                ) {
                    submitOtp();
                }
            });

            input.addEventListener('keydown', function (event) {

                if (
                    event.key === 'Backspace' &&
                    !this.value &&
                    index > 0
                ) {
                    inputs[index - 1].focus();
                    inputs[index - 1].select();
                }

                if (
                    event.key === 'ArrowLeft' &&
                    index > 0
                ) {
                    event.preventDefault();
                    inputs[index - 1].focus();
                }

                if (
                    event.key === 'ArrowRight' &&
                    index < inputs.length - 1
                ) {
                    event.preventDefault();
                    inputs[index + 1].focus();
                }
            });

            input.addEventListener('paste', function (event) {

                event.preventDefault();

                const pasted = (
                    event.clipboardData || window.clipboardData
                )
                    .getData('text')
                    .replace(/\D/g, '')
                    .slice(0, 4);

                if (!pasted) {
                    return;
                }

                pasted.split('').forEach(function (digit, digitIndex) {
                    if (inputs[digitIndex]) {
                        inputs[digitIndex].value = digit;
                    }
                });

                updateCode();

                if (hiddenCode.value.length === inputs.length) {
                    submitOtp();
                    return;
                }

                const nextIndex = Math.min(
                    pasted.length,
                    inputs.length - 1
                );

                inputs[nextIndex].focus();
                inputs[nextIndex].select();
            });
        });
    }

    setupOtpInputs();


    /*
     * ============================================================
     * AJAX REGISTRATION -> OTP (no page redirect in between)
     * ============================================================
     *
     * Fortify's RegisteredUserController, for a JSON-accepting request,
     * returns a bare 201 with an empty body (not a redirect) — see
     * vendor/laravel/fortify/src/Http/Responses/RegisterResponse.php.
     * That's what lets this stay on the same page: submit via fetch(),
     * and on success open #menu-otp directly instead of relying on the
     * next full page load + the verification_pending session flag
     * (layouts/app.blade.php still does that too, as the fallback for a
     * user who closes this sheet and comes back later unverified).
     */
    function setupAjaxRegistration() {
        document.querySelectorAll('form.ajax-register-form').forEach(function (form) {

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                const submitButton = form.querySelector('button[type="submit"]');
                const emailInput = form.querySelector('input[name="email"]');
                const token = form.querySelector('input[name="_token"]');

                if (submitButton) {
                    submitButton.disabled = true;
                }

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token ? token.value : '',
                        'Accept': 'application/json',
                    },
                    body: new FormData(form),
                })
                    .then(function (response) {
                        if (response.ok) {
                            openOtpSheet(emailInput ? emailInput.value : '');
                            return;
                        }

                        return response.json()
                            .catch(function () {
                                return {};
                            })
                            .then(function (data) {
                                showRegistrationError(data);
                            });
                    })
                    .catch(function () {
                        if (window.AppToast) {
                            AppToast.error('Something went wrong. Please try again.');
                        }
                    })
                    .finally(function () {
                        if (submitButton) {
                            submitButton.disabled = false;
                        }
                    });
            });
        });
    }

    function openOtpSheet(email) {
        const otpMenu = document.getElementById('menu-otp');
        const hider = document.querySelector('.menu-hider');

        if (!otpMenu || !hider) {
            window.location.reload();
            return;
        }

        const emailDisplay = document.getElementById('otp-email');

        if (emailDisplay && email) {
            emailDisplay.textContent = email;
        }

        document.querySelectorAll('.menu-active').forEach(function (element) {
            element.classList.remove('menu-active');
        });

        otpMenu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function showRegistrationError(data) {
        const message = data && data.errors
            ? Object.values(data.errors)[0][0]
            : (data && data.message) || 'Something went wrong. Please try again.';

        if (window.AppToast) {
            AppToast.error(message);
        }
    }

    setupAjaxRegistration();

    /**
     * "Send Recovery Email" (#menu-forgot, components/action-sheets.blade.php)
     * — same AJAX convention as setupAjaxRegistration() above: Fortify's
     * password.email endpoint already returns a clean response for an
     * Accept: application/json request (empty 200 on success via
     * SuccessfulPasswordResetLinkRequestResponse, 422 {message, errors} on
     * failure), so there's no need for a separate request-reset page —
     * submit via fetch(), toast the result, close the sheet on success.
     */
    function setupAjaxForgotPassword() {
        document.querySelectorAll('form.ajax-forgot-form').forEach(function (form) {

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                const submitButton = form.querySelector('button[type="submit"]');
                const token = form.querySelector('input[name="_token"]');

                if (submitButton) {
                    submitButton.disabled = true;
                }

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token ? token.value : '',
                        'Accept': 'application/json',
                    },
                    body: new FormData(form),
                })
                    .then(function (response) {
                        if (response.ok) {
                            if (window.AppToast) {
                                AppToast.success('If that email exists, a recovery link is on its way.');
                            }

                            form.reset();

                            const closeBtn = form.closest('.menu')?.querySelector('.close-menu');

                            if (closeBtn) {
                                closeBtn.click();
                            }

                            return;
                        }

                        return response.json()
                            .catch(function () {
                                return {};
                            })
                            .then(function (data) {
                                showRegistrationError(data);
                            });
                    })
                    .catch(function () {
                        if (window.AppToast) {
                            AppToast.error('Something went wrong. Please try again.');
                        }
                    })
                    .finally(function () {
                        if (submitButton) {
                            submitButton.disabled = false;
                        }
                    });
            });
        });
    }

    setupAjaxForgotPassword();

    /*
     * ============================================================
     * GENERIC CONFIRM ACTION SHEET
     * ============================================================
     *
     * #menu-confirm (components/action-sheets.blade.php) ships as a
     * static "Are you sure?" sheet with no wiring of its own — this
     * turns it into a reusable one for any destructive/irreversible
     * action, matching the same "one generic sheet, repointed per use"
     * approach as #menu-success. cloneNode() on the proceed button
     * strips any listener a PREVIOUS call attached, so repeated calls
     * (e.g. confirming Delete for two different campaigns in the same
     * page load) never stack multiple onConfirm callbacks on top of
     * each other. Plain reassignment, not a listener registration — safe
     * to redo on every navigation, unlike the block above.
     */
    window.confirmAction = function (options) {
        options = options || {};

        const titleEl = document.getElementById('menu-confirm-title');
        const bodyEl = document.getElementById('menu-confirm-body');
        const proceedBtn = document.getElementById('menu-confirm-proceed-btn');

        if (!titleEl || !bodyEl || !proceedBtn) {
            return;
        }

        titleEl.textContent = options.title || 'Are you sure?';
        bodyEl.textContent = options.body || 'This action cannot be undone.';

        const freshBtn = proceedBtn.cloneNode(true);
        proceedBtn.parentNode.replaceChild(freshBtn, proceedBtn);

        if (options.onConfirm) {
            freshBtn.addEventListener('click', options.onConfirm);
        }

        const menu = document.getElementById('menu-confirm');
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) {
            return;
        }

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    };
});

/*
 * PINCH-TO-ZOOM DISABLE (app-wide)
 *
 * touch-action:pan-x pan-y (app-theme.css) already blocks it on
 * Android/Chromium. iOS Safari also fires non-standard "gesture*" events
 * for pinch independent of touch-action, and can still zoom via a
 * two-finger touchmove in some versions — both are blocked here as a
 * safety net. Registered outside DOMContentLoaded since touch/gesture
 * listeners don't need the DOM ready, and { passive: false } is required
 * on touchmove for preventDefault() to actually take effect. This file
 * only ever executes once (see layouts/app.blade.php), so this was
 * always effectively one-time anyway — no guard needed here either way.
 */
['gesturestart', 'gesturechange', 'gestureend'].forEach(function (type) {
    document.addEventListener(type, function (event) {
        event.preventDefault();
    });
});

document.addEventListener('touchmove', function (event) {
    if (event.touches.length > 1) {
        event.preventDefault();
    }
}, { passive: false });

/*
 * SEGMENTED CONTROL — keep the active option visible.
 *
 * .segmented-control scrolls horizontally when its options don't fit
 * (app-theme.css), so a pre-selected option near the end (e.g.
 * ?status=rejected) would start off-screen. Runs on every Turbo
 * navigation (this file loads once; the listener is registered once).
 */
document.addEventListener('turbo:load', function () {
    document.querySelectorAll('.segmented-control').forEach(function (control) {
        const active = control.querySelector('a.active');

        if (active && control.scrollWidth > control.clientWidth) {
            control.scrollLeft = active.offsetLeft - (control.clientWidth - active.offsetWidth) / 2;
        }
    });
});
