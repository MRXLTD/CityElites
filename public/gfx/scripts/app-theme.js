document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const modeStorageKey = 'InfluencerApp-Theme';
    const accentStorageKey = 'InfluencerApp-Accent';
    const isAuthenticated = body.hasAttribute('data-authenticated');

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
     * currentMode and every function below are redeclared on EVERY run of
     * this callback (once for the real page load, then again on every
     * Turbo navigation — see layouts/app.blade.php's big <head> comment
     * and gfx/scripts/app-turbo-once-patch.js for why this callback
     * itself needs to keep firing repeatedly rather than just once). That
     * re-declaration is deliberate and correct FOR CODE THAT RUNS
     * SYNCHRONOUSLY WITHIN THE SAME INVOCATION — closing over "this run's"
     * body/currentMode is exactly right there. It becomes a real bug for
     * anything registered as a LISTENER that's meant to only ever be
     * registered ONCE (see the window.__appThemeGlobalsInitialized guard
     * further down): such a listener, if it closed directly over THIS
     * run's local functions, would keep calling the FIRST run's stale
     * applyResolvedTheme/setMode/etc forever, operating on the original
     * (by-then long-discarded) body reference instead of whichever one is
     * actually live. window.__appTheme (assigned at the bottom of this
     * function, unconditionally, every run) is the fix — it's always
     * repointed at the CURRENT run's fresh implementations, and every
     * once-only listener below calls through it instead of closing over
     * these locals directly.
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
         * Queried fresh every call rather than cached once at DOMContentLoaded:
         * the sidebar menu's Dark Mode switch lives in menu-main.blade.php,
         * which is only injected into the DOM later via data-menu-load AJAX
         * when the user first opens the menu — a NodeList captured up front
         * would never contain it, and the switch would stay stuck "off".
         */
        document.querySelectorAll('input[type="checkbox"][data-toggle-theme]').forEach(function (control) {
            control.checked = resolved === 'dark';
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
     * Always repointed at THIS run's fresh implementations — see the big
     * comment above currentMode's declaration for why this exists at all.
     */
    window.__appTheme = {
        setMode: setMode,
        setAccent: setAccent,
        resolveTheme: resolveTheme,
        getCurrentMode: function () { return currentMode; },
    };

    /*
     * ============================================================
     * ONE-TIME GLOBAL SETUP
     * ============================================================
     *
     * Everything in this block registers a listener meant to exist
     * exactly once for the whole session — on `document`, on the
     * prefers-color-scheme MediaQueryList, or (for the MutationObservers)
     * on document.documentElement specifically (the <html> element, which
     * Turbo's PageRenderer never replaces — only document.body itself is
     * swapped — so observing documentElement with subtree:true keeps
     * working correctly across every future navigation with no need to
     * ever re-observe). Re-running any of this on every navigation, the
     * same way the rest of this callback correctly does, would register
     * an additional duplicate listener each time — for the click
     * delegations specifically, that means each click firing once per
     * navigation-so-far, compounding for the whole session (e.g. toggling
     * a checkbox after 3 navigations would flip it 3 times — visually
     * often indistinguishable from doing nothing at all, which is exactly
     * the kind of bug that's confusing to track down live).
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
         * Catches the moment menu-main.blade.php's Dark Mode switch is
         * actually added to the page (AJAX-injected on first menu open)
         * so it shows the correct state immediately, even if the user
         * opens the menu without having triggered applyResolvedTheme()
         * again since page load.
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
         * call (not a cached reference), so this stays correct even
         * though document.body itself gets replaced by Turbo on every
         * navigation.
         */
        let lockedScrollY = 0;

        function lockBodyScroll() {
            lockedScrollY = window.scrollY;
            document.body.style.position = 'fixed';
            document.body.style.top = '-' + lockedScrollY + 'px';
            document.body.style.left = '0';
            document.body.style.right = '0';
        }

        function unlockBodyScroll() {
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
 * ============================================================
 * TAP OUTSIDE TO DISMISS (app-wide)
 * ============================================================
 *
 * .menu-hider (app-theme.css) is now permanently pointer-events:none —
 * see that rule's own comment for the full story, in short: a WebKit
 * hit-testing bug was letting it intercept clicks meant for the sheet on
 * top of it, and pointer-events:none is the one fix for that which isn't
 * itself at the mercy of z-index/compositing-layer behavior. The
 * necessary side effect: .menu-hider can never be a click's
 * event.target again, so vendor's own dismiss-on-backdrop-tap (custom.js
 * binds '.close-menu, .menu-hider' to the same "clear every .menu-active"
 * handler) silently stopped doing anything for the backdrop half of that
 * pair.
 *
 * This replaces it with an equivalent that doesn't depend on any
 * specific element receiving the click: on any click, if a sheet is
 * open and the click landed outside it, close it. Coordinate/DOM-
 * ancestry based (Node.contains), not hit-testing based — .menu-hider's
 * own layer-order bug can't affect this because this never asks the
 * browser "what's at this point," only "was the real click target inside
 * the open sheet."
 *
 * Registered outside DOMContentLoaded, same reasoning as the pinch-zoom
 * block just above: this is a plain delegated listener that doesn't need
 * the DOM ready, and this file only ever executes once per session (see
 * layouts/app.blade.php), so registering it here — rather than inside
 * the DOMContentLoaded block above, which app-turbo.js's redispatch
 * mechanism deliberately re-runs on every Turbo navigation — is what
 * keeps this a single, permanent listener instead of one more copy
 * stacking on `document` per navigation.
 *
 * Capture phase, not bubble: dismissing needs to happen BEFORE the click
 * reaches whatever element it actually landed on, so a tap that lands on
 * a page element peeking out from behind a detached sheet (these sheets
 * don't cover the full screen) closes the sheet WITHOUT ALSO activating
 * that element underneath — the same "click through" risk .menu-hider
 * itself used to block by sitting in front of the page and swallowing
 * the click entirely. A bubble-phase listener would run too late to stop
 * that; by the time it fired, the element actually clicked would already
 * have handled the event.
 *
 * [data-menu]/.close-menu/.menu-hider are excluded so this only ever
 * steps in for clicks that don't already mean something else — vendor's
 * own click handling (custom.js) already does the right thing for those
 * (clears every .menu-active, activates whatever the trigger points at),
 * and pre-empting it here would turn "switch to a different sheet while
 * one is already open" into "close the current sheet and do nothing,"
 * requiring a second click.
 *
 * A sheet can carry data-menu-return="some-other-menu-id" (e.g. the
 * campaign wizard/edit page's #menu-cover-crop, which points back at the
 * step it was opened from) for sheets that are a SUB-step of another
 * sheet rather than a standalone dismissable one — tapping outside those
 * needs to reveal the sheet underneath, not close everything and leave
 * nothing open. Sheets without it (the common case: action-sheets, the
 * sidebar, a wizard's own numbered steps) just close normally.
 */
document.addEventListener('click', function (event) {
    const activeMenu = document.querySelector('.menu.menu-active');

    if (!activeMenu || activeMenu.contains(event.target)) {
        return;
    }

    if (event.target.closest && event.target.closest('[data-menu], .close-menu, .menu-hider')) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    const returnId = activeMenu.getAttribute('data-menu-return');
    const returnMenu = returnId ? document.getElementById(returnId) : null;

    document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });

    const hider = document.querySelector('.menu-hider');

    if (returnMenu) {
        returnMenu.classList.add('menu-active');

        if (hider) {
            hider.classList.add('menu-active');
        }
    } else if (hider) {
        hider.classList.remove('menu-active');
    }
}, true);
